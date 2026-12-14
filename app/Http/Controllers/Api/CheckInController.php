<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CheckIn;
use App\Models\Device;
use App\Services\AuditService;
use App\Services\ClasificadorHorario;
use App\Services\EmployeeResolver;
use App\Services\GeofenceService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckInController extends Controller
{
    public function __construct(
        private readonly GeofenceService $geofence,
        private readonly EmployeeResolver $employees,
    ) {}

    public function checar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tipo' => ['required', 'string', 'in:entrada,salida'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'precision_metros' => ['nullable', 'numeric', 'min:0'],
            'fecha_dispositivo' => ['nullable', 'date'],
            'checkin_type' => ['nullable', 'string', 'in:huella,facial'],
            'client_uuid' => ['nullable', 'string', 'uuid'],
            'device' => ['nullable', 'array'],
            'device.uuid' => ['nullable', 'string', 'max:255'],
            'device.nombre' => ['nullable', 'string', 'max:255'],
            'device.marca' => ['nullable', 'string', 'max:255'],
            'device.modelo' => ['nullable', 'string', 'max:255'],
            'device.plataforma' => ['nullable', 'string', 'max:255'],
            'device.version_so' => ['nullable', 'string', 'max:255'],
            'device.app_version' => ['nullable', 'string', 'max:255'],
        ]);

        // Idempotency: if client_uuid already exists, return existing checkin
        if (! empty($data['client_uuid'])) {
            $existing = CheckIn::byClientUuid($data['client_uuid'])->first();
            if ($existing) {
                $workCenter = $existing->workCenter;

                return response()->json([
                    'success' => true,
                    'registrada' => false,
                    'check_in' => [
                        'id' => $existing->id,
                        'tipo' => $existing->tipo,
                        'checkin_type' => $existing->checkin_type,
                        'sync_status' => $existing->sync_status,
                        'fecha' => $existing->created_at->toISOString(),
                        'dentro_rango' => $existing->dentro_rango,
                        'distancia_metros' => (float) $existing->distancia_metros,
                        'lat' => (float) $existing->lat,
                        'lng' => (float) $existing->lng,
                        'work_center' => $workCenter ? [
                            'id' => $workCenter->id,
                            'nombre' => $workCenter->nombre,
                            'radio_metros' => $workCenter->radio_metros,
                        ] : null,
                    ],
                    'mensaje' => $this->mensaje($existing),
                ]);
            }
        }

        $user = $request->user();

        $employee = $this->employees->forUser($user);

        if (! $employee) {
            throw ValidationException::withMessages([
                'tipo' => ['El usuario no tiene colaborador asignado.'],
            ]);
        }

        if (! $employee->activo) {
            throw ValidationException::withMessages([
                'tipo' => ['El colaborador está dado de baja.'],
            ]);
        }

        $device = $this->resolveDevice($user, $data['device'] ?? []);
        $fechaDispositivo = $this->normalizarFechaDispositivo($data['fecha_dispositivo'] ?? null);

        $checkIn = AuditService::withoutGenericEvents(function () use ($employee, $user, $device, $data, $fechaDispositivo) {
            $checkIn = DB::transaction(function () use ($employee, $user, $device, $data, $fechaDispositivo) {
                return $this->geofence->registrar(
                    employee: $employee,
                    userId: $user->id,
                    device: $device,
                    tipo: $data['tipo'],
                    lat: (float) $data['lat'],
                    lng: (float) $data['lng'],
                    precisionMetros: isset($data['precision_metros']) ? (float) $data['precision_metros'] : null,
                    fechaDispositivo: $fechaDispositivo,
                );
            });

            $checkIn->clasificacion_horario = ClasificadorHorario::clasificar(
                $employee,
                $checkIn->fecha_dispositivo ?? $checkIn->created_at,
                $checkIn->tipo,
            );

            // Update with biometric and sync info
            if (! empty($data['checkin_type'])) {
                $checkIn->checkin_type = $data['checkin_type'];
            }
            $checkIn->sync_status = CheckIn::SYNC_STATUS_NORMAL;
            if (! empty($data['client_uuid'])) {
                $checkIn->client_uuid = $data['client_uuid'];
            }
            $checkIn->save();

            return $checkIn;
        });

        AuditService::append('created', 'CheckIn', $checkIn->id, ['current' => $checkIn->toArray()]);

        $workCenter = $checkIn->workCenter;

        return response()->json([
            'success' => true,
            'registrada' => true,
            'check_in' => [
                'id' => $checkIn->id,
                'tipo' => $checkIn->tipo,
                'checkin_type' => $checkIn->checkin_type,
                'sync_status' => $checkIn->sync_status,
                'fecha' => $checkIn->created_at->toISOString(),
                'dentro_rango' => $checkIn->dentro_rango,
                'distancia_metros' => (float) $checkIn->distancia_metros,
                'lat' => (float) $checkIn->lat,
                'lng' => (float) $checkIn->lng,
                'work_center' => $workCenter ? [
                    'id' => $workCenter->id,
                    'nombre' => $workCenter->nombre,
                    'radio_metros' => $workCenter->radio_metros,
                ] : null,
            ],
            'mensaje' => $this->mensaje($checkIn),
        ]);
    }

    public function syncPending(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tipo' => ['required', 'string', 'in:entrada,salida'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'precision_metros' => ['nullable', 'numeric', 'min:0'],
            'fecha_dispositivo' => ['nullable', 'date'],
            'checkin_type' => ['required', 'string', 'in:huella,facial'],
            'pending_checkin_datetime' => ['required', 'date'],
            'client_uuid' => ['required', 'string', 'uuid'],
            'device' => ['nullable', 'array'],
            'device.uuid' => ['nullable', 'string', 'max:255'],
            'device.nombre' => ['nullable', 'string', 'max:255'],
            'device.marca' => ['nullable', 'string', 'max:255'],
            'device.modelo' => ['nullable', 'string', 'max:255'],
            'device.plataforma' => ['nullable', 'string', 'max:255'],
            'device.version_so' => ['nullable', 'string', 'max:255'],
            'device.app_version' => ['nullable', 'string', 'max:255'],
        ]);

        // Idempotency
        $existing = CheckIn::byClientUuid($data['client_uuid'])->first();
        if ($existing) {
            $workCenter = $existing->workCenter;

            return response()->json([
                'success' => true,
                'registrada' => false,
                'check_in' => [
                    'id' => $existing->id,
                    'tipo' => $existing->tipo,
                    'checkin_type' => $existing->checkin_type,
                    'sync_status' => $existing->sync_status,
                    'fecha' => $existing->created_at->toISOString(),
                    'dentro_rango' => $existing->dentro_rango,
                    'distancia_metros' => (float) $existing->distancia_metros,
                    'lat' => (float) $existing->lat,
                    'lng' => (float) $existing->lng,
                    'work_center' => $workCenter ? [
                        'id' => $workCenter->id,
                        'nombre' => $workCenter->nombre,
                        'radio_metros' => $workCenter->radio_metros,
                    ] : null,
                ],
                'mensaje' => $this->mensaje($existing),
            ]);
        }

        $user = $request->user();

        $employee = $this->employees->forUser($user);

        if (! $employee) {
            throw ValidationException::withMessages([
                'tipo' => ['El usuario no tiene colaborador asignado.'],
            ]);
        }

        if (! $employee->activo) {
            throw ValidationException::withMessages([
                'tipo' => ['El colaborador está dado de baja.'],
            ]);
        }

        $device = $this->resolveDevice($user, $data['device'] ?? []);
        $fechaDispositivo = $this->normalizarFechaDispositivo($data['fecha_dispositivo'] ?? null);
        $fechaPendiente = $this->normalizarFechaDispositivo($data['pending_checkin_datetime']);

        $checkIn = AuditService::withoutGenericEvents(function () use ($employee, $user, $device, $data, $fechaDispositivo, $fechaPendiente) {
            $checkIn = DB::transaction(function () use ($employee, $user, $device, $data, $fechaDispositivo) {
                return $this->geofence->registrar(
                    employee: $employee,
                    userId: $user->id,
                    device: $device,
                    tipo: $data['tipo'],
                    lat: (float) $data['lat'],
                    lng: (float) $data['lng'],
                    precisionMetros: isset($data['precision_metros']) ? (float) $data['precision_metros'] : null,
                    fechaDispositivo: $fechaDispositivo,
                );
            });

            $checkIn->clasificacion_horario = ClasificadorHorario::clasificar(
                $employee,
                $fechaPendiente,
                $checkIn->tipo,
            );

            $checkIn->checkin_type = $data['checkin_type'];
            $checkIn->sync_status = CheckIn::SYNC_STATUS_PENDIENTE;
            $checkIn->pending_checkin_datetime = $fechaPendiente;
            $checkIn->synced_at = now();
            $checkIn->client_uuid = $data['client_uuid'];
            $checkIn->save();

            return $checkIn;
        });

        AuditService::append('created', 'CheckIn', $checkIn->id, ['current' => $checkIn->toArray()]);

        $workCenter = $checkIn->workCenter;

        return response()->json([
            'success' => true,
            'registrada' => true,
            'check_in' => [
                'id' => $checkIn->id,
                'tipo' => $checkIn->tipo,
                'checkin_type' => $checkIn->checkin_type,
                'sync_status' => $checkIn->sync_status,
                'fecha' => $checkIn->created_at->toISOString(),
                'dentro_rango' => $checkIn->dentro_rango,
                'distancia_metros' => (float) $checkIn->distancia_metros,
                'lat' => (float) $checkIn->lat,
                'lng' => (float) $checkIn->lng,
                'work_center' => $workCenter ? [
                    'id' => $workCenter->id,
                    'nombre' => $workCenter->nombre,
                    'radio_metros' => $workCenter->radio_metros,
                ] : null,
            ],
            'mensaje' => $this->mensaje($checkIn),
        ]);
    }

    private function resolveDevice($user, array $deviceData): Device
    {
        $uuid = $deviceData['uuid'] ?? null;

        if ($uuid) {
            return Device::updateOrCreate(
                ['uuid' => $uuid],
                array_merge($deviceData, [
                    'user_id' => $user->id,
                    'ultima_conexion_at' => now(),
                    'activo' => true,
                ])
            );
        }

        return Device::firstOrCreate(
            ['uuid' => 'device-'.$user->id.'-'.now()->format('YmdHisu')],
            [
                'user_id' => $user->id,
                'ultima_conexion_at' => now(),
                'activo' => true,
            ]
        );
    }

    /**
     * Normaliza un timestamp enviado por el dispositivo a la zona horaria de la aplicación.
     *
     * La app móvil envía estos valores con `Date#toISOString()`, es decir UTC con sufijo "Z".
     * Eloquent persiste el reloj tal cual, por lo que un valor UTC se guardaba sin convertir y
     * luego se leía como hora local, quedando con horas de diferencia respecto a `created_at`
     * y clasificando mal el horario. Se convierte aquí, en la frontera de entrada.
     */
    private function normalizarFechaDispositivo(?string $value): ?Carbon
    {
        return $value === null
            ? null
            : Carbon::parse($value)->setTimezone(config('app.timezone'));
    }

    private function mensaje(CheckIn $checkIn): string
    {
        if (! $checkIn->workCenter) {
            return 'Checada registrada, pero no se encontró un centro de trabajo válido.';
        }

        if ($checkIn->dentro_rango) {
            return "Checada de {$checkIn->tipo} registrada dentro del área de {$checkIn->workCenter->nombre}.";
        }

        return 'Checada registrada FUERA del área. Distancia: '.round((float) $checkIn->distancia_metros).' m.';
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CheckIn;
use App\Models\Device;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeResolver;
use App\Tenancy\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly EmployeeResolver $employees,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['nullable', 'string', 'required_without_all:login,email'],
            'login' => ['nullable', 'string', 'required_without_all:username,email'],
            'email' => ['nullable', 'string', 'required_without_all:username,login'],
            'password' => ['required', 'string'],
            'device' => ['nullable', 'array'],
        ]);

        $field = match (true) {
            filled($data['username'] ?? null) => 'username',
            filled($data['login'] ?? null) => 'login',
            default => 'email',
        };

        $identifier = (string) $data[$field];
        $errorField = $field;

        $user = User::query()
            ->where(function ($query) use ($identifier): void {
                $query->where('email', $identifier)->orWhere('username', $identifier);
            })
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                $errorField => ['Credenciales incorrectas.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                $errorField => ['El usuario está inactivo.'],
            ]);
        }

        if ($user->hasRole('super_admin')) {
            throw ValidationException::withMessages([
                $errorField => ['El super administrador no puede acceder a la aplicación móvil.'],
            ]);
        }

        $membership = $user->memberships()->where('active', true)->first();

        if (! $membership || ! in_array($membership->role, ['admin', 'revisor', 'consulta'], true)) {
            throw ValidationException::withMessages([
                $errorField => ['El usuario no tiene una membresía activa en una cooperativa.'],
            ]);
        }

        $company = $membership->company;

        if (! $company || $company->status !== 'active') {
            throw ValidationException::withMessages([
                $errorField => ['La cooperativa no está activa.'],
            ]);
        }

        return $this->tenants->runFor($company, function () use ($user, $data, $errorField): JsonResponse {
            $employee = $this->employees->forUser($user);
            $hasEmployees = Employee::query()->exists();

            if (! $employee && $hasEmployees) {
                throw ValidationException::withMessages([
                    $errorField => ['El usuario no tiene colaborador asignado.'],
                ]);
            }

            if (isset($data['device'])) {
                $this->actualizarDispositivo($user, $data['device']);
            }

            $token = $user->createToken('app-'.($data['device']['uuid'] ?? 'mobile'))->plainTextToken;

            return response()->json([
                'success' => true,
                'token' => $token,
                'user' => $this->perfil($user, $employee),
            ]);
        }, $user->getKey(), $membership->role);
    }

    public function estado(Request $request): JsonResponse
    {
        $user = $request->user();
        $employee = $this->employees->forUser($user);

        if ($employee) {
            $employee->load('workCenter');
        }

        $ultimaChecada = CheckIn::query()
            ->with(['workCenter', 'device'])
            ->where('user_id', $user->getKey())
            ->latest('id')
            ->first();

        return response()->json([
            'success' => true,
            'user' => $this->perfil($user, $employee),
            'ultima_checada' => $ultimaChecada ? $this->checada($ultimaChecada) : null,
            'server_time' => now()->toISOString(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['success' => true]);
    }

    private function perfil(User $user, ?Employee $employee = null): array
    {
        $employee ??= $this->employees->forUser($user);
        $workCenter = $employee?->workCenter;
        $devices = $this->employees->devicesFor($user);

        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'employee' => $employee ? [
                'id' => $employee->getKey(),
                'numero_empleado' => $employee->numero_empleado,
                'nombre_completo' => $employee->nombre_completo,
                'email' => $employee->email,
                'telefono' => $employee->telefono,
            ] : null,
            'work_center' => $workCenter ? [
                'id' => $workCenter->getKey(),
                'nombre' => $workCenter->nombre,
                'direccion' => $workCenter->direccion,
                'lat' => (float) $workCenter->lat,
                'lng' => (float) $workCenter->lng,
                'radio_metros' => $workCenter->radio_metros,
            ] : null,
            'devices' => $devices->map(fn (Device $device): array => [
                'id' => $device->getKey(),
                'uuid' => $device->uuid,
                'marca' => $device->marca,
                'modelo' => $device->modelo,
            ])->values()->all(),
        ];
    }

    private function checada(CheckIn $checkIn): array
    {
        return [
            'id' => $checkIn->getKey(),
            'tipo' => $checkIn->tipo,
            'lat' => (float) $checkIn->lat,
            'lng' => (float) $checkIn->lng,
            'precision_metros' => $checkIn->precision_metros,
            'distancia_metros' => $checkIn->distancia_metros,
            'dentro_rango' => $checkIn->dentro_rango,
            'fecha' => $checkIn->created_at?->toISOString(),
            'fecha_dispositivo' => $checkIn->fecha_dispositivo?->toISOString(),
            'work_center' => $checkIn->workCenter?->nombre,
            'device' => $checkIn->device?->modelo,
        ];
    }

    private function actualizarDispositivo(User $user, array $deviceData): void
    {
        $uuid = $deviceData['uuid'] ?? null;

        if (! $uuid) {
            return;
        }

        $device = Device::firstOrCreate(
            ['uuid' => $uuid],
            [
                'nombre' => $deviceData['nombre'] ?? null,
                'marca' => $deviceData['marca'] ?? null,
                'modelo' => $deviceData['modelo'] ?? null,
                'plataforma' => $deviceData['plataforma'] ?? null,
                'version_so' => $deviceData['version_so'] ?? null,
                'app_version' => $deviceData['app_version'] ?? null,
            ]
        );

        $device->fill([
            'nombre' => $deviceData['nombre'] ?? $device->nombre,
            'marca' => $deviceData['marca'] ?? $device->marca,
            'modelo' => $deviceData['modelo'] ?? $device->modelo,
            'plataforma' => $deviceData['plataforma'] ?? $device->plataforma,
            'version_so' => $deviceData['version_so'] ?? $device->version_so,
            'app_version' => $deviceData['app_version'] ?? $device->app_version,
            'user_id' => $user->getKey(),
            'ultima_conexion_at' => now(),
        ]);
        $device->save();
    }
}

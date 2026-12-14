<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use App\Services\EmployeeResolver;
use App\Tenancy\TenantManager;
use App\Tenancy\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly EmployeeResolver $employees,
        private readonly TenantResolver $resolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('tenancy.enabled', true)) {
            return $next($request);
        }

        $user = $request->user() ?? Auth::user();

        if (! $user) {
            return $next($request);
        }

        if ($user->hasRole('super_admin')) {
            return $this->deny($request, 'El super administrador no tiene acceso operativo.');
        }

        if (! $user->is_active) {
            return $this->deny($request, 'Usuario inactivo.');
        }

        try {
            $resolved = $this->resolver->resolveForUser($user);
        } catch (\RuntimeException) {
            return $this->deny($request, 'No hay una membresía activa para este usuario.');
        }

        $membership = $resolved['membership'];
        $company = $resolved['company'];

        if ($company->status !== 'active') {
            return $this->deny($request, 'La cooperativa no está activa.');
        }

        $this->tenants->connect($company, $user->getKey(), $membership->role);

        try {
            $employee = $this->employees->forUser($user);
            $hasEmployees = Employee::query()->exists();
        } catch (\Throwable $exception) {
            $this->tenants->reset();

            throw $exception;
        }

        if ($employee === null && $hasEmployees) {
            $this->tenants->reset();

            return $this->deny($request, 'El usuario debe tener un colaborador vinculado.');
        }

        $request->attributes->set('tenant_company', $company);
        $request->attributes->set('tenant_membership', $membership);

        try {
            return $next($request);
        } catch (\Throwable $exception) {
            $this->tenants->reset();

            throw $exception;
        }
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->tenants->reset();
    }

    private function deny(Request $request, string $message): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        abort(403, $message);
    }
}

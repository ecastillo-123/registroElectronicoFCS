<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? Auth::user();

        if ($user && (bool) ($user->must_change_password ?? false)) {
            if ($this->isExempt($request)) {
                return $next($request);
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return new JsonResponse([
                    'message' => 'Debes cambiar tu contraseña antes de continuar.',
                    'error' => 'password_change_required',
                    'code' => 'password_change_required',
                ], 403);
            }

            if ($user->hasRole('super_admin') || $request->is('central', 'central/*')) {
                return redirect()->to(url('/central/change-password'));
            }

            return redirect()->to(url('/admin/change-password'));
        }

        return $next($request);
    }

    private function isExempt(Request $request): bool
    {
        return $request->is('api/v1/auth/change-password')
            || $request->is('api/v1/auth/logout')
            || $request->is('admin/change-password')
            || $request->routeIs('filament.admin.pages.change-password')
            || $request->is('admin/logout')
            || $request->routeIs('filament.admin.auth.logout')
            || $request->is('central/change-password')
            || $request->routeIs('filament.central.pages.change-password');
    }
}

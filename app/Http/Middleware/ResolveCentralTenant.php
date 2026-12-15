<?php

namespace App\Http\Middleware;

use App\Tenancy\CentralTenantContext;
use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ResolveCentralTenant
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly CentralTenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? Auth::user();

        if (! $user || ! $user->hasRole('super_admin')) {
            abort(403);
        }

        if (! config('tenancy.enabled', true)) {
            return $next($request);
        }

        $company = $this->context->selectedCompany();

        if ($company === null) {
            return $next($request);
        }

        $this->tenants->connectReadOnly($company);
        $request->attributes->set('central_company', $company);

        try {
            return $next($request);
        } finally {
            $this->tenants->reset();
        }
    }
}

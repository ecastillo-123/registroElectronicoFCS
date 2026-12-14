<?php

namespace App\Tenancy;

use App\Models\Company;
use App\Models\Membership;
use App\Models\User;

class TenantResolver
{
    public const ALLOWED_ROLES = ['admin', 'revisor', 'consulta'];

    /**
     * Resolve the active cooperative membership and company for a central user.
     *
     * @return array{membership: Membership, company: Company}
     */
    public function resolveForUser(User $user): array
    {
        $membership = $user->memberships()
            ->where('active', true)
            ->whereIn('role', self::ALLOWED_ROLES)
            ->orderBy('id')
            ->first();

        if (! $membership) {
            throw new \RuntimeException('No active cooperative membership found.');
        }

        $company = $membership->company;

        if (! $company) {
            throw new \RuntimeException('Membership has no company.');
        }

        return [
            'membership' => $membership,
            'company' => $company,
        ];
    }
}

<?php

namespace App\Tenancy;

use App\Models\Company;
use Illuminate\Database\Eloquent\Collection;

class CentralTenantContext
{
    public const SESSION_KEY = 'central_company_id';

    public function selectedCompany(): ?Company
    {
        $companyId = session(self::SESSION_KEY);

        if (filled($companyId)) {
            $company = Company::query()
                ->whereKey($companyId)
                ->where('status', 'active')
                ->first();

            if ($company !== null) {
                return $company;
            }
        }

        return $this->activeCompanies()->first();
    }

    public function setCompany(Company|int $company): void
    {
        $companyId = $company instanceof Company ? $company->getKey() : $company;

        session([self::SESSION_KEY => $companyId]);
    }

    /**
     * @return Collection<int, Company>
     */
    public function activeCompanies(): Collection
    {
        return Company::query()
            ->where('status', 'active')
            ->orderBy('id')
            ->get();
    }
}

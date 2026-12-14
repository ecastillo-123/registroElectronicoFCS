<?php

namespace App\Tenancy;

final readonly class TenantContext
{
    public function __construct(
        public int $companyId,
        public ?int $userId = null,
        public ?string $role = null,
        public ?string $dbName = null,
    ) {}
}

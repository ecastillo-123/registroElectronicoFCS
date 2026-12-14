<?php

namespace App\Tenancy;

interface TenantDatabaseDriver
{
    public function create(string $database): void;

    public function drop(string $database): void;

    public function exists(string $database): bool;
}

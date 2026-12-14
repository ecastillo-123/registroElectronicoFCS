<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    /** @var list<string> */
    public const CENTRAL_SHARED_ROLES = ['super_admin', 'admin', 'revisor', 'consulta'];

    protected $connection = 'central';

    public static function isCentralShared(string $name): bool
    {
        return in_array($name, self::CENTRAL_SHARED_ROLES, true);
    }
}

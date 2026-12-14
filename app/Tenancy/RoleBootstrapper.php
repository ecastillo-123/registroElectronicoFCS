<?php

namespace App\Tenancy;

use App\Models\Permission;
use App\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleBootstrapper
{
    /** @var list<string> */
    public const PERMISSIONS = [
        'ver_checadas',
        'validar_checadas',
        'gestionar_centros',
        'gestionar_empresas',
        'gestionar_empleados',
        'gestionar_usuarios',
        'gestionar_roles',
        'gestionar_jornadas',
        'gestionar_calendario',
        'gestionar_reglas',
        'gestionar_incidencias',
        'gestionar_correcciones',
        'ver_auditoria',
        'ver_reportes',
    ];

    public static function ensure(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $revisor = Role::firstOrCreate(['name' => 'revisor', 'guard_name' => 'web']);
        $consulta = Role::firstOrCreate(['name' => 'consulta', 'guard_name' => 'web']);
        $superAdmin = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $admin->syncPermissions(self::PERMISSIONS);
        $revisor->syncPermissions(['ver_checadas', 'validar_checadas', 'gestionar_incidencias', 'gestionar_correcciones', 'ver_reportes']);
        $consulta->syncPermissions(['ver_checadas']);
        $superAdmin->syncPermissions(self::PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

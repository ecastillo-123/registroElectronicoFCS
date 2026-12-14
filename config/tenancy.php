<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Multitenancy rollout flag
    |--------------------------------------------------------------------------
    |
    | When disabled, the central and tenant connections both point at the
    | legacy single database, restoring the single-DB runtime behaviour.
    |
    */
    'enabled' => env('TENANCY_ENABLED', true),

    'central_connection' => 'central',

    'tenant_connection' => 'tenant',

    'default_connection' => env('TENANCY_ENABLED', true) ? 'central' : env('DB_CONNECTION', 'sqlite'),

    'db_prefix' => env('TENANCY_DB_PREFIX', 'checador_'),

    'identifier_pattern' => '/^[a-z0-9_]+$/',

    'sqlite_directory' => env('TENANCY_SQLITE_DIRECTORY'),

    'migrations' => [
        'central' => database_path('migrations/central'),
        'tenant' => database_path('migrations/tenant'),
    ],

    'backup' => [
        'path' => env('TENANCY_BACKUP_PATH', storage_path('app/tenancy-backups')),
        'mysqldump' => env('TENANCY_MYSQLDUMP_BINARY', 'mysqldump'),
        'mysql' => env('TENANCY_MYSQL_BINARY', 'mysql'),
        'timeout' => (int) env('TENANCY_BACKUP_TIMEOUT', 600),
    ],

    'provisioning' => [
        'password_length' => 8,
        'bootstrap_username' => 'admin',
    ],

    'super_admin' => [
        'name' => env('TENANCY_SUPER_ADMIN_NAME'),
        'email' => env('TENANCY_SUPER_ADMIN_EMAIL'),
        'username' => env('TENANCY_SUPER_ADMIN_USERNAME'),
        'password' => env('TENANCY_SUPER_ADMIN_PASSWORD'),
    ],

    'legacy' => [
        'database' => env('TENANCY_LEGACY_DATABASE', env('DB_DATABASE', 'checador')),
        'company_name' => 'Federación Centro Sur',
        'slug' => 'federacion-centro-sur',
        'db_name' => 'checador',
    ],
];

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tenant database settings
    |--------------------------------------------------------------------------
    |
    | Every tenant gets its own database. The tenant connection is built at
    | runtime from the "template" connection (by default the central one),
    | with only the database name swapped out.
    |
    */

    'template_connection' => env('TENANCY_TEMPLATE_CONNECTION', env('DB_CONNECTION', 'sqlite')),

    'database_prefix' => env('TENANCY_DB_PREFIX', 'buraq_tenant_'),

    // Used only when the template connection is SQLite: one file per tenant.
    'sqlite_path' => env('TENANCY_SQLITE_PATH', database_path('tenants')),

    'migrations_path' => 'database/migrations/tenant',

    // Drop the tenant database when a tenant is deleted.
    'drop_database_on_delete' => env('TENANCY_DROP_DB_ON_DELETE', true),

];

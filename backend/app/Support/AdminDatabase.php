<?php

namespace App\Support;

/**
 * Runs schema-changing work (firm DB create/migrate/drop) with the admin DB account.
 * Tenant connections are built from tenancy.database.template_tenant_connection,
 * so pointing that at the admin connection for the duration of the callback makes
 * stancl's CreateDatabase/MigrateDatabase/DeleteDatabase use the privileged account,
 * while normal requests keep using the DML-only account.
 */
final class AdminDatabase
{
    public static function connection(): ?string
    {
        return config('database.admin_connection') ?: null;
    }

    public static function run(callable $callback): mixed
    {
        $admin = self::connection();
        if (!$admin) {
            return $callback();
        }

        $previous = config('tenancy.database.template_tenant_connection');
        config(['tenancy.database.template_tenant_connection' => $admin]);
        try {
            return $callback();
        } finally {
            config(['tenancy.database.template_tenant_connection' => $previous]);
            if (tenancy()->initialized) {
                tenancy()->end();
            }
            app('db')->purge('tenant');
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Support\AdminDatabase;
use Illuminate\Console\Command;

/** Central + every firm DB migration with the admin account (used by scripts/deploy.sh). */
class MigrateAllCommand extends Command
{
    protected $signature = 'db:migrate-all {--force : Required in production}';
    protected $description = 'Run central and tenant migrations using the admin DB connection';

    public function handle(): int
    {
        $force = (bool) $this->option('force');

        return AdminDatabase::run(function () use ($force) {
            $central = ['--force' => $force];
            if ($admin = AdminDatabase::connection()) {
                $central['--database'] = $admin;
            }
            if ($this->call('migrate', $central) !== self::SUCCESS) {
                return self::FAILURE;
            }
            return $this->call('tenants:migrate', ['--force' => $force]);
        });
    }
}

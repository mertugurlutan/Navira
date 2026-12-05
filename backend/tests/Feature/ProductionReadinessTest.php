<?php

namespace Tests\\Feature;

use Illuminate\\Support\\Facades\\Cache;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TenantTestCase;

class ProductionReadinessTest extends TenantTestCase
{
    public function test_local_test_environment_is_not_ready(): void
    {
        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('FAIL APP_ENV is production')
            ->expectsOutputToContain('FAIL Queue is asynchronous')
            ->expectsOutputToContain('PASS KVKK retention period set for every firm')
            ->assertFailed();
    }

    public function test_detects_firm_db_behind_on_migrations(): void
    {
        $this->inTenant(fn () => DB::table('migrations')->where('migration', 'like', '%privacy_tracking')->delete());

        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('FAIL Every firm DB is migrated (db:migrate-all) — '.$this->tenant->id)
            ->assertFailed();
    }

    public function test_up_to_date_dbs_and_fresh_scheduler_and_backup_pass(): void
    {
        Cache::forever('scheduler:last_run', now()->toIso8601String());
        $marker = tempnam(sys_get_temp_dir(), 'bk');
        file_put_contents($marker, now()->utc()->format('Y-m-d\\TH:i:s\\Z'));
        config(['backup.last_success_file' => $marker]);

        try {
            $this->artisan('app:production-readiness')
                ->expectsOutputToContain('PASS Every firm DB is migrated')
                ->expectsOutputToContain('PASS Central migrations are up to date')
                ->expectsOutputToContain('PASS Scheduler ran in the last 5 minutes')
                ->expectsOutputToContain('PASS Last successful backup is recent')
                ->expectsOutputToContain('PASS Content-Security-Policy is strict');
        } finally {
            unlink($marker);
        }
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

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
        file_put_contents($marker, now()->utc()->format('Y-m-d\TH:i:s\Z'));
        $backupDir = sys_get_temp_dir().'/navira-backup-readiness-'.uniqid();
        $latestBackup = $backupDir.'/20261207T000000Z';
        $binDir = sys_get_temp_dir().'/navira-age-bin-'.uniqid();
        mkdir($latestBackup, 0777, true);
        mkdir($binDir, 0777, true);
        file_put_contents($latestBackup.'/backup.tar.gz.age', 'encrypted fixture');
        file_put_contents($latestBackup.'/ENCRYPTED', "age-encrypted-v1\n");
        $ageBinary = $binDir.'/age';
        file_put_contents($ageBinary, "#!/bin/sh\nexit 0\n");
        chmod($ageBinary, 0755);
        $oldPath = getenv('PATH') ?: '';
        putenv('PATH='.$binDir.PATH_SEPARATOR.$oldPath);
        config([
            'backup.last_success_file' => $marker,
            'backup.directory' => $backupDir,
            'backup.encryption_required' => true,
            'backup.age_recipient' => 'age1testrecipient',
        ]);

        try {
            $this->artisan('app:production-readiness')
                ->expectsOutputToContain('PASS Every firm DB is migrated')
                ->expectsOutputToContain('PASS Central migrations are up to date')
                ->expectsOutputToContain('PASS Scheduler ran in the last 5 minutes')
                ->expectsOutputToContain('PASS Last successful backup is recent')
                ->expectsOutputToContain('PASS Backup encryption is enforced')
                ->expectsOutputToContain('PASS Encrypted backup recipient is configured')
                ->expectsOutputToContain('PASS age encryption utility is installed')
                ->expectsOutputToContain('PASS Latest backup set is encrypted')
                ->expectsOutputToContain('PASS Content-Security-Policy is strict');
        } finally {
            putenv('PATH='.$oldPath);
            unlink($marker);
            unlink($latestBackup.'/backup.tar.gz.age');
            unlink($latestBackup.'/ENCRYPTED');
            unlink($ageBinary);
            rmdir($latestBackup);
            rmdir($backupDir);
            rmdir($binDir);
        }
    }
}

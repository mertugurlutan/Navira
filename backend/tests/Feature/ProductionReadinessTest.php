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
        config(['app.url' => 'https://api.navira.com']);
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
            'backup.age_recipient' => 'age1zvkyg2lqzraa2lnjvqej32nkuu0ues2s82hzrye869xeexvn73equnujwj',
        ]);
        $configuredRecipient = trim((string) config('backup.age_recipient'));
        $this->assertSame('age1zvkyg2lqzraa2lnjvqej32nkuu0ues2s82hzrye869xeexvn73equnujwj', $configuredRecipient);
        $validator = new \ReflectionMethod(\App\Console\Commands\ProductionReadinessCommand::class, 'ageRecipientIsValid');
        $this->assertTrue($validator->invoke(new \App\Console\Commands\ProductionReadinessCommand(), $configuredRecipient));

        try {
            $this->artisan('app:production-readiness')
                ->expectsOutputToContain('PASS APP_URL uses HTTPS and a real domain')
                ->expectsOutputToContain('PASS APP_KEY is configured')
                ->expectsOutputToContain('PASS Encrypted backup recipient is configured')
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
    public function test_queue_readiness_ignores_reserved_jobs_and_flags_overdue_unreserved_jobs(): void
    {
        $central = config('tenancy.database.central_connection') ?: config('database.default');
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => $central,
            'queue.connections.database.table' => 'queue_jobs',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => $central,
            'queue.failed.table' => 'failed_jobs',
        ]);

        $old = now()->subMinutes(20)->getTimestamp();
        DB::connection($central)->table('queue_jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 1,
            'reserved_at' => $old,
            'available_at' => $old,
            'created_at' => $old,
        ]);

        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('PASS Queue table is on the central DB and not named "jobs"')
            ->expectsOutputToContain('PASS No queued work older than 10 minutes (queue:work running)');

        DB::connection($central)->table('queue_jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $old,
            'created_at' => $old,
        ]);

        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('FAIL No queued work older than 10 minutes (queue:work running) — 1 bekleyen iş')
            ->assertFailed();
    }

    public function test_readiness_warns_when_failed_queue_table_is_missing(): void
    {
        $central = config('tenancy.database.central_connection') ?: config('database.default');
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => $central,
            'queue.connections.database.table' => 'queue_jobs',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => $central,
            'queue.failed.table' => 'missing_failed_jobs',
        ]);

        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('WARN Failed queue jobs table is readable — failed_jobs tablosu bulunamadı: missing_failed_jobs')
            ->expectsOutputToContain('WARN No failed queue jobs — Başarısız işler denetlenemedi');
    }

    public function test_invalid_backup_success_marker_is_reported_instead_of_crashing_readiness(): void
    {
        $marker = tempnam(sys_get_temp_dir(), 'navira-invalid-backup-marker-');
        file_put_contents($marker, 'not-a-valid-timestamp');
        config(['backup.last_success_file' => $marker]);

        try {
            $this->artisan('app:production-readiness')
                ->expectsOutputToContain('FAIL Last successful backup is recent (BACKUP_LAST_SUCCESS_FILE)')
                ->assertFailed();
        } finally {
            @unlink($marker);
        }
    }

    public function test_missing_queue_table_is_not_reported_as_healthy(): void
    {
        $central = config('tenancy.database.central_connection') ?: config('database.default');
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => $central,
            'queue.connections.database.table' => 'missing_queue_jobs',
        ]);

        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('FAIL Queue table is on the central DB and not named "jobs"')
            ->expectsOutputToContain('WARN No queued work older than 10 minutes (queue:work running) — Queue tablosu bulunamadı veya okunamadı')
            ->assertFailed();
    }

    public function test_invalid_scheduler_heartbeat_is_reported_instead_of_crashing_readiness(): void
    {
        Cache::forever('scheduler:last_run', 'not-a-valid-timestamp');

        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('FAIL Scheduler ran in the last 5 minutes (cron schedule:run)')
            ->assertFailed();
    }

    public function test_app_key_must_decode_to_the_configured_cipher_key_length(): void
    {
        config(['app.key' => 'base64:'.str_repeat('!', 48)]);

        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('FAIL APP_KEY is configured')
            ->assertFailed();
    }

    public function test_https_localhost_is_not_accepted_as_a_production_domain(): void
    {
        config(['app.url' => 'https://localhost']);

        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('FAIL APP_URL uses HTTPS and a real domain')
            ->assertFailed();
    }

    public function test_age_recipient_must_have_a_valid_bech32_public_key_shape(): void
    {
        $validator = new \ReflectionMethod(\App\Console\Commands\ProductionReadinessCommand::class, 'ageRecipientIsValid');
        $this->assertTrue($validator->invoke(new \App\Console\Commands\ProductionReadinessCommand(), 'age1zvkyg2lqzraa2lnjvqej32nkuu0ues2s82hzrye869xeexvn73equnujwj'));

        config(['backup.age_recipient' => 'age1'.str_repeat('a', 58)]);

        $this->artisan('app:production-readiness')
            ->expectsOutputToContain('FAIL Encrypted backup recipient is configured (BACKUP_AGE_RECIPIENT)')
            ->assertFailed();
    }

}

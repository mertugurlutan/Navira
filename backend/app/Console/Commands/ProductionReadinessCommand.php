<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\AdminDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-launch / post-deploy check. FAIL = must be fixed before going live (exit code 1).
 * WARN = works, but a feature is degraded or an operational duty is unverified.
 */
class ProductionReadinessCommand extends Command
{
    protected $signature = 'app:production-readiness';
    protected $description = 'Check configuration, database, queue, scheduler, backups and privacy settings before production';

    private bool $failed = false;

    private function check(string $label, bool $passed, string $level = 'fail', ?string $hint = null): void
    {
        if ($passed) {
            $this->line("<fg=green>PASS</> {$label}");
            return;
        }
        if ($level === 'warn') {
            $this->line("<fg=yellow>WARN</> {$label}".($hint ? " — {$hint}" : ''));
            return;
        }
        $this->failed = true;
        $this->line("<fg=red>FAIL</> {$label}".($hint ? " — {$hint}" : ''));
    }

    private function safely(callable $probe, mixed $fallback = false): mixed
    {
        try {
            return $probe();
        } catch (\Throwable) {
            return $fallback;
        }
    }

    private function logLevelIsSafe(): bool
    {
        $name = (string) config('logging.default');
        $channel = config('logging.channels.'.$name, []);
        $names = ($channel['driver'] ?? null) === 'stack' ? ($channel['channels'] ?? []) : [$name];
        foreach ($names as $channelName) {
            if (in_array(strtolower((string) config('logging.channels.'.$channelName.'.level', 'debug')), ['debug', 'trace'], true)) {
                return false;
            }
        }
        return true;
    }

    private function isRealSecret(string $value, int $min = 24): bool
    {
        return strlen($value) >= $min && !str_contains($value, 'REPLACE_WITH');
    }

    private function appKeyIsValid(): bool
    {
        $key = (string) config('app.key');
        if (!str_starts_with($key, 'base64:')) {
            return false;
        }

        $decoded = base64_decode(substr($key, 7), true);
        $expectedLength = match (strtoupper((string) config('app.cipher'))) {
            'AES-128-CBC', 'AES-128-GCM' => 16,
            'AES-256-CBC', 'AES-256-GCM' => 32,
            default => 0,
        };

        return $expectedLength > 0 && is_string($decoded) && strlen($decoded) === $expectedLength;
    }

    private function appUrlUsesRealDomain(): bool
    {
        $url = parse_url((string) config('app.url'));
        if (!is_array($url) || strtolower((string) ($url['scheme'] ?? '')) !== 'https') {
            return false;
        }

        $host = strtolower(rtrim((string) ($url['host'] ?? ''), '.'));
        if (
            $host === ''
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || !str_contains($host, '.')
        ) {
            return false;
        }

        foreach (['.localhost', '.local', '.test', '.example', '.invalid', '.example.com', '.example.net', '.example.org'] as $suffix) {
            if ($host === ltrim($suffix, '.') || str_ends_with($host, $suffix)) {
                return false;
            }
        }

        return true;
    }

    private function ageRecipientIsValid(string $recipient): bool
    {
        if (preg_match('/^age1[023456789acdefghjklmnpqrstuvwxyz]{58}$/', $recipient) !== 1) {
            return false;
        }

        $alphabet = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
        $values = [];
        foreach (str_split(substr($recipient, 4)) as $character) {
            $value = strpos($alphabet, $character);
            if ($value === false) {
                return false;
            }
            $values[] = $value;
        }

        // Verify the Bech32 checksum (polymod == 1), not just the age1 prefix/length.
        $hrp = 'age';
        $expanded = [];
        foreach (str_split($hrp) as $character) {
            $expanded[] = ord($character) >> 5;
        }
        $expanded[] = 0;
        foreach (str_split($hrp) as $character) {
            $expanded[] = ord($character) & 31;
        }

        $generators = [0x3b6a57b2, 0x26508e6d, 0x1ea119fa, 0x3d4233dd, 0x2a1462b3];
        $checksum = 1;
        foreach (array_merge($expanded, $values) as $value) {
            $top = $checksum >> 25;
            $checksum = (($checksum & 0x1ffffff) << 5) ^ $value;
            foreach ($generators as $index => $generator) {
                if ((($top >> $index) & 1) !== 0) {
                    $checksum ^= $generator;
                }
            }
        }

        return $checksum === 1;
    }

    /** Migration names on disk that are not recorded in the given connection's migrations table. */
    private function pendingMigrations(string $path, ?string $connection = null): array
    {
        $files = collect(glob($path.'/*.php'))->map(fn ($file) => basename($file, '.php'));
        $ran = DB::connection($connection)->table('migrations')->pluck('migration');
        return $files->diff($ran)->values()->all();
    }

    /** True when the API account cannot create/alter/drop (MySQL/MariaDB only). */
    private function apiAccountHasNoDdl(): ?bool
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return null;
        }
        $grants = collect(DB::select('SHOW GRANTS FOR CURRENT_USER()'))->map(fn ($row) => strtoupper((string) array_values((array) $row)[0]));
        return !$grants->contains(fn ($grant) => str_contains($grant, 'ALL PRIVILEGES') || preg_match('/\b(CREATE|DROP|ALTER)\b(?! ROUTINE)/', $grant));
    }

    public function handle(): int
    {
        // Capture global backup configuration before tenant bootstrappers switch connections.
        $configuredAgeRecipient = trim((string) config('backup.age_recipient'));
        $default = (string) config('database.default');
        $db = 'database.connections.'.$default;

        $this->info('Uygulama');
        $this->check('APP_ENV is production', app()->environment('production'));
        $this->check('APP_DEBUG is disabled', !config('app.debug'));
        $this->check('APP_URL uses HTTPS and a real domain', $this->appUrlUsesRealDomain());
        $this->check('APP_KEY is configured', $this->appKeyIsValid());
        $this->check('Log level is not debug', $this->logLevelIsSafe());
        $this->check('Session cookies require HTTPS', (bool) config('session.secure'));
        $this->check('Session data is encrypted', (bool) config('session.encrypt'));
        $this->check('API token lifetime is 30 days or less', (int) config('sanctum.expiration') > 0 && (int) config('sanctum.expiration') <= 43200);
        $csp = (string) config('security.csp');
        $this->check('Content-Security-Policy is strict', str_contains($csp, "script-src 'self'") && !str_contains($csp, 'unsafe-inline') && !str_contains($csp, 'unsafe-eval'));
        $this->check('Trusted proxies configured (real client IP for IP rule and rate limits)', (bool) config('app.trusted_proxies'), 'warn', 'TLS/proxy arkasındaysa TRUSTED_PROXIES ayarlanmazsa herkes proxy IP\'siyle görünür');
        $this->check('Storage is writable', is_writable(storage_path('app')) && is_writable(storage_path('logs')));

        $this->info('Veritabanı');
        $this->check('Database driver is MySQL or MariaDB', in_array($default, ['mysql', 'mariadb'], true));
        $this->check('Database username is not root', config($db.'.username') !== 'root');
        $this->check('Database password is set and not a placeholder', $this->isRealSecret((string) config($db.'.password')));
        $connected = $this->safely(fn () => (bool) DB::connection()->getPdo());
        $this->check('Database connection works', $connected);
        $admin = AdminDatabase::connection();
        $this->check('Separate admin DB connection for migrations/onboarding (DB_ADMIN_CONNECTION)', $admin && config("database.connections.{$admin}.username") !== config($db.'.username'));
        if ($connected) {
            $noDdl = $this->safely(fn () => $this->apiAccountHasNoDdl(), false);
            $this->check('API DB account has no CREATE/ALTER/DROP rights', $noDdl !== false, 'fail', 'deploy/db-users.sql');
            $central = $this->safely(fn () => $this->pendingMigrations(database_path('migrations'), $admin), ['?']);
            $this->check('Central migrations are up to date', $central === [], 'fail', $central ? implode(', ', $central) : null);

            $tenantPath = database_path('migrations/tenant');
            $behind = [];
            $retentionMissing = [];
            foreach ($this->safely(fn () => Tenant::all(), collect()) as $tenant) {
                $pending = $this->safely(fn () => $tenant->run(fn () => $this->pendingMigrations($tenantPath)), ['?']);
                if ($pending) $behind[] = $tenant->id;
                if (!$tenant->data_retention_months) $retentionMissing[] = $tenant->id;
            }
            $this->check('Every firm DB is migrated (db:migrate-all)', !$behind, 'fail', $behind ? implode(', ', $behind) : null);
            $this->check('KVKK retention period set for every firm', !$retentionMissing, 'warn', $retentionMissing ? implode(', ', $retentionMissing) : null);
        }

        $this->info('Kuyruk ve zamanlayıcı');
        $queue = (string) config('queue.default');
        $this->check('Queue is asynchronous (not sync)', !in_array($queue, ['sync', 'null'], true));
        if ($queue === 'database' && $connected) {
            $qc = config('queue.connections.database.connection');
            $qt = (string) config('queue.connections.database.table');
            $queueTableReady = $qt !== 'jobs'
                && $this->safely(fn () => Schema::connection($qc)->hasTable($qt), false);
            $this->check('Queue table is on the central DB and not named "jobs"', $queueTableReady);

            if ($queueTableReady) {
                // Reserved rows may be actively processed by a worker; only unreserved,
                // overdue rows indicate a queue worker that is not keeping up.
                $stuck = $this->safely(
                    fn () => DB::connection($qc)->table($qt)
                        ->whereNull('reserved_at')
                        ->where('available_at', '<', now()->subMinutes(10)->getTimestamp())
                        ->count(),
                    null,
                );
                $this->check(
                    'No queued work older than 10 minutes (queue:work running)',
                    $stuck === 0,
                    'fail',
                    $stuck === null ? 'Queue tablosu okunamadı' : "{$stuck} bekleyen iş",
                );
            } else {
                $this->check('No queued work older than 10 minutes (queue:work running)', false, 'warn', 'Queue tablosu bulunamadı veya okunamadı');
            }

            $failedDriver = (string) config('queue.failed.driver');
            if (in_array($failedDriver, ['database', 'database-uuids'], true)) {
                $failedConnection = config('queue.failed.database') ?: $default;
                $failedTable = (string) config('queue.failed.table');
                $failedJobs = $this->safely(function () use ($failedConnection, $failedTable): ?int {
                    if (!Schema::connection($failedConnection)->hasTable($failedTable)) {
                        return null;
                    }

                    return DB::connection($failedConnection)->table($failedTable)->count();
                }, null);
                $this->check(
                    'Failed queue jobs table is readable',
                    $failedJobs !== null,
                    'warn',
                    $failedJobs === null ? "failed_jobs tablosu bulunamadı: {$failedTable}" : null,
                );
                $this->check(
                    'No failed queue jobs',
                    $failedJobs === 0,
                    'warn',
                    $failedJobs === null ? 'Başarısız işler denetlenemedi' : "{$failedJobs} başarısız iş: php artisan queue:failed",
                );
            } else {
                $this->check('Failed queue jobs are inspectable', false, 'warn', "QUEUE_FAILED_DRIVER={$failedDriver}; sağlayıcı panelinden kontrol edin");
            }
        }
        $heartbeat = $this->safely(fn () => Cache::get('scheduler:last_run'), null);
        $schedulerFresh = $this->safely(
            fn () => $heartbeat && Carbon::parse($heartbeat)->gt(now()->subMinutes(5)),
            false,
        );
        $this->check('Scheduler ran in the last 5 minutes (cron schedule:run)', $schedulerFresh);

        $this->info('Yedekleme');
        $marker = (string) config('backup.last_success_file');
        $fresh = $this->safely(function () use ($marker): bool {
            if ($marker === '' || !is_readable($marker)) {
                return false;
            }

            $timestamp = trim((string) file_get_contents($marker));
            return $timestamp !== ''
                && Carbon::parse($timestamp)->gt(now()->subHours((int) config('backup.max_age_hours')));
        }, false);
        $this->check('Last successful backup is recent (BACKUP_LAST_SUCCESS_FILE)', $fresh, 'fail', $marker ? null : 'scripts/backup.sh cron + BACKUP_LAST_SUCCESS_FILE');
        $this->check('Backup encryption is enforced (BACKUP_ENCRYPTION_REQUIRED=true)', (bool) config('backup.encryption_required'));
        $recipient = $configuredAgeRecipient;
        $recipientValid = $this->ageRecipientIsValid($recipient);
        $this->check(
            'Encrypted backup recipient is configured (BACKUP_AGE_RECIPIENT)',
            $recipientValid,
            'fail',
            $recipientValid ? null : 'BACKUP_AGE_RECIPIENT biçimi/Bech32 checksum geçersiz (length '.strlen($recipient).')',
        );
        $ageInstalled = function_exists('shell_exec')
            && $this->safely(fn () => trim((string) shell_exec('command -v age 2>/dev/null')) !== '', false);
        $this->check('age encryption utility is installed', $ageInstalled);
        $backupSets = glob(rtrim((string) config('backup.directory'), '/').'/20*', GLOB_ONLYDIR) ?: [];
        sort($backupSets);
        $latestBackup = $backupSets ? end($backupSets) : null;
        $encryptedLatest = $latestBackup && is_file($latestBackup.'/backup.tar.gz.age')
            && is_file($latestBackup.'/ENCRYPTED')
            && !glob($latestBackup.'/*.sql.gz')
            && !is_file($latestBackup.'/storage-app.tar.gz')
            && !is_file($latestBackup.'/databases.txt');
        $this->check('Latest backup set is encrypted and contains no plaintext dumps', (bool) $encryptedLatest, 'fail', 'BACKUP_AGE_RECIPIENT ayarlayıp yeni şifreli yedek alın');

        $this->info('Dış servisler');
        $mailer = (string) config('mail.default');
        $this->check('Mail is configured (reports by e-mail)', !in_array($mailer, ['log', 'array'], true) && config('mail.from.address') !== 'hello@example.com', 'warn');
        $this->check('Google Places API key is configured', $this->isRealSecret((string) config('services.google_places.key'), 20));
        $this->check('Google Routes API key is configured', $this->isRealSecret((string) config('services.google_routes.key'), 20), 'warn', 'mesafe elle girilir');
        $this->check('Expo push access token is configured', $this->isRealSecret((string) config('services.expo_push.access_token'), 20), 'warn', 'Expo "enhanced security" açıksa zorunlu');
        $twilioReady = $this->isRealSecret((string) config('services.twilio.account_sid'), 20)
            && $this->isRealSecret((string) config('services.twilio.auth_token'), 20)
            && (bool) config('services.twilio.sms_from');
        $this->check('Twilio SMS customer notifications are configured', $twilioReady, 'warn', 'Bildirim için müşteri izni, E.164 telefon ve Twilio sender gerekir');
        if (config('services.twilio.whatsapp_from')) {
            $this->check('Twilio WhatsApp sender and approved Content Template are configured',
                (bool) config('services.twilio.whatsapp_content_sid'), 'warn', 'İşletme kaynaklı WhatsApp bildirimleri onaylı ContentSid şablonu ister');
        }

        $this->newLine();
        if ($this->failed) {
            $this->error('Üretime hazır değil. FAIL satırlarını düzeltin, sonra: php artisan config:clear && php artisan app:production-readiness');
            return self::FAILURE;
        }
        $this->info('Kontroller geçti. Güvenlik duvarı, TLS ve yedeklerin uzak kopyasını sunucu tarafında ayrıca doğrulayın.');
        return self::SUCCESS;
    }
}

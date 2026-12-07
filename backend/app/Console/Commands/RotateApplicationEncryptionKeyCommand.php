<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\AdminDatabase;
use App\Support\CrmSensitiveData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class RotateApplicationEncryptionKeyCommand extends Command
{
    protected $signature = 'app:rotate-encryption-key {--dry-run : Count encrypted fields without changing them}';
    protected $description = 'Re-encrypt stored application secrets and personal data with the current APP_KEY';

    private function hasPreviousKey(): bool
    {
        $current = (string) config('app.key');
        if (!str_starts_with($current, 'base64:') || strlen($current) < 40) {
            return false;
        }

        foreach ((array) config('app.previous_keys', []) as $previous) {
            $previous = (string) $previous;
            if ($previous !== '' && !hash_equals($current, $previous)) {
                return true;
            }
        }

        return false;
    }

    private function assertColumnExists(string $connection, string $table, string $column): void
    {
        if (!Schema::connection($connection)->hasColumn($table, $column)) {
            throw new RuntimeException("Missing required encryption column: {$table}.{$column}");
        }
    }

    private function countColumn(string $connection, string $table, string $column): int
    {
        $this->assertColumnExists($connection, $table, $column);

        return DB::connection($connection)->table($table)
            ->whereNotNull($column)
            ->where($column, '<>', '')
            ->count();
    }

    private function rotateEncryptedColumn(string $connection, string $table, string $column): int
    {
        $this->assertColumnExists($connection, $table, $column);
        $rotated = 0;

        DB::connection($connection)->table($table)
            ->whereNotNull($column)
            ->where($column, '<>', '')
            ->select(['id', $column])
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($connection, $table, $column, &$rotated): void {
                DB::connection($connection)->transaction(function () use ($rows, $connection, $table, $column, &$rotated): void {
                    foreach ($rows as $row) {
                        // A decryption failure aborts this batch; never guess whether ciphertext is plaintext.
                        $plain = Crypt::decryptString((string) $row->{$column});
                        DB::connection($connection)->table($table)->where('id', $row->id)->update([
                            $column => Crypt::encryptString($plain),
                        ]);
                        $rotated++;
                    }
                });
            });

        return $rotated;
    }

    private function countCrmRows(string $connection, string $table): int
    {
        if (!Schema::connection($connection)->hasTable($table)) {
            throw new RuntimeException("Missing required CRM table: {$table}");
        }

        return DB::connection($connection)->table($table)->whereNotNull('details')->count();
    }

    private function rotateCrmTable(string $connection, string $table, string $kindColumn, string $section): int
    {
        if (!Schema::connection($connection)->hasTable($table)) {
            throw new RuntimeException("Missing required CRM table: {$table}");
        }

        $rotated = 0;
        DB::connection($connection)->table($table)
            ->select(['id', $kindColumn, 'details'])
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($connection, $table, $kindColumn, $section, &$rotated): void {
                DB::connection($connection)->transaction(function () use ($rows, $connection, $table, $kindColumn, $section, &$rotated): void {
                    foreach ($rows as $row) {
                        $details = json_decode($row->details ?: '{}', true, 512, JSON_THROW_ON_ERROR);
                        if (!is_array($details)) {
                            throw new RuntimeException("Invalid CRM JSON details in {$table} row {$row->id}");
                        }

                        $reencrypted = CrmSensitiveData::reencrypt($section, (string) $row->{$kindColumn}, $details);
                        if ($reencrypted !== $details) {
                            DB::connection($connection)->table($table)->where('id', $row->id)->update([
                                'details' => json_encode($reencrypted, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            ]);
                            $rotated++;
                        }
                    }
                });
            });

        return $rotated;
    }

    private function centralConnection(): string
    {
        return AdminDatabase::connection()
            ?: (string) config('tenancy.database.central_connection', config('database.default'));
    }

    public function handle(): int
    {
        if (!$this->hasPreviousKey()) {
            $this->error('APP_PREVIOUS_KEYS içinde mevcut APP_KEY dışında en az bir eski anahtar bulunmalı.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $central = $this->centralConnection();
        $this->info($dryRun ? 'Şifreleme anahtarı geçişi — dry-run' : 'Şifreleme anahtarı geçişi');

        try {
            $centralCounts = [
                'platform_users.totp_secret' => $this->countColumn($central, 'platform_users', 'totp_secret'),
                'integration_api_tokens.signature_secret' => $this->countColumn($central, 'integration_api_tokens', 'signature_secret'),
            ];

            if (!$dryRun) {
                $centralCounts = [
                    'platform_users.totp_secret' => $this->rotateEncryptedColumn($central, 'platform_users', 'totp_secret'),
                    'integration_api_tokens.signature_secret' => $this->rotateEncryptedColumn($central, 'integration_api_tokens', 'signature_secret'),
                ];
            }

            foreach ($centralCounts as $scope => $count) {
                $this->line(($dryRun ? 'Taranacak' : 'Yenilenen')." {$scope}: {$count}");
                if (!$dryRun && $count > 0) {
                    Log::info('Application encryption key rotation completed', ['scope' => $scope, 'record_count' => $count]);
                }
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Merkezi veritabanı anahtar geçişi başarısız; APP_PREVIOUS_KEYS değerlerini kaldırmayın.');
            $this->line('Tanı: '.class_basename($exception).' @ '.basename($exception->getFile()).':'.$exception->getLine());
            return self::FAILURE;
        }

        $failed = false;
        // Load tenant batches before switching connections; do not keep a central DB cursor open
        // while tenancy swaps the active database connection for each tenant.
        Tenant::query()->orderBy('id')->chunkById(50, function ($tenants) use ($dryRun, &$failed): void {
            foreach ($tenants as $tenant) {
                try {
                    $counts = $tenant->run(function () use ($dryRun): array {
                        $connection = DB::getDefaultConnection();

                        if ($dryRun) {
                            return [
                                'users.phone' => $this->countColumn($connection, 'users', 'phone'),
                                'users.totp_secret' => $this->countColumn($connection, 'users', 'totp_secret'),
                                'drivers.license_no' => $this->countColumn($connection, 'drivers', 'license_no'),
                                'crm_records.details' => $this->countCrmRows($connection, 'crm_records'),
                                'crm_profiles.details' => $this->countCrmRows($connection, 'crm_profiles'),
                            ];
                        }

                        return [
                            'users.phone' => $this->rotateEncryptedColumn($connection, 'users', 'phone'),
                            'users.totp_secret' => $this->rotateEncryptedColumn($connection, 'users', 'totp_secret'),
                            'drivers.license_no' => $this->rotateEncryptedColumn($connection, 'drivers', 'license_no'),
                            'crm_records.details' => $this->rotateCrmTable($connection, 'crm_records', 'kind', 'resources'),
                            'crm_profiles.details' => $this->rotateCrmTable($connection, 'crm_profiles', 'entity', 'profiles'),
                        ];
                    });

                    foreach ($counts as $scope => $count) {
                        $this->line("{$tenant->id} — ".($dryRun ? 'Aday' : 'Yenilenen')." {$scope}: {$count}");
                        if (!$dryRun && $count > 0) {
                            Log::info('Tenant encryption key rotation completed', [
                                'tenant_id' => $tenant->id,
                                'scope' => $scope,
                                'record_count' => $count,
                            ]);
                        }
                    }
                } catch (Throwable $exception) {
                    $failed = true;
                    report($exception);
                    $this->error("{$tenant->id}: anahtar geçişi başarısız; eski anahtarları APP_PREVIOUS_KEYS içinde tutun.");
                    $this->line("Tanı: ".class_basename($exception)." @ ".basename($exception->getFile()).":".$exception->getLine());
                }
            }
        });

        if ($failed) {
            return self::FAILURE;
        }

        if ($dryRun) {
            $this->info('Dry-run tamamlandı; hiçbir veri değiştirilmedi.');
            return self::SUCCESS;
        }

        $this->info('Anahtar geçişi tamamlandı. Eski anahtarları APP_PREVIOUS_KEYS içinden ancak eski anahtarla oluşturulmuş yedekler artık geri yüklenmeyecek duruma geldikten sonra kaldırın.');
        return self::SUCCESS;
    }
}

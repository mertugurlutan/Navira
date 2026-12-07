<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only age inventory for access logs. Age bands are reporting aids only;
 * they are not retention periods and this command never deletes records.
 */
class AccessLogRetentionReportCommand extends Command
{
    protected $signature = 'privacy:access-log-retention-report {--tenant= : Limit tenant logs to one tenant ID}';
    protected $description = 'Show aggregate access-log age bands without exposing log details or deleting records';

    public function handle(): int
    {
        $now = now('UTC');
        $cutoff12Months = $now->copy()->subMonths(12)->toDateTimeString();
        $cutoff3Years = $now->copy()->subYears(3)->toDateTimeString();
        $rows = [];
        $failed = false;
        $tenantFilter = $this->option('tenant');
        $tenantFound = false;

        $tenants = Tenant::query();
        if ($tenantFilter !== null && $tenantFilter !== '') {
            $tenants->whereKey($tenantFilter);
        }

        foreach ($tenants->get() as $tenant) {
            $tenantFound = true;

            try {
                $tenantRows = $tenant->run(fn (): ?array => $this->aggregate(
                    'personal_data_access_logs',
                    'tenant:'.$tenant->id,
                    $cutoff12Months,
                    $cutoff3Years,
                ));

                if ($tenantRows === null) {
                    $failed = true;
                    $this->warn("{$tenant->id}: personal_data_access_logs tablosu bulunamadı");
                    continue;
                }

                $rows = array_merge($rows, $tenantRows);
            } catch (\Throwable $exception) {
                $failed = true;
                report($exception);
                $this->error("{$tenant->id}: erişim logu özeti alınamadı");
            }
        }

        if ($tenantFilter !== null && $tenantFilter !== '' && !$tenantFound) {
            $this->error("Tenant bulunamadı: {$tenantFilter}");
            return self::FAILURE;
        }

        $central = config('tenancy.database.central_connection') ?: config('database.default');
        $platformRows = $this->aggregate(
            'platform_data_access_logs',
            'platform',
            $cutoff12Months,
            $cutoff3Years,
            $central,
        );

        if ($platformRows === null) {
            $failed = true;
            $this->warn('platform_data_access_logs tablosu bulunamadı');
        } else {
            $rows = array_merge($rows, $platformRows);
        }

        $this->line('İmha kayıtları en az '.(int) config('privacy.destruction_minimum_years', 3).' yıl korunur. Diğer erişim loglarının süresi veri sorumlusu onayı bekler. Bu rapor hiçbir kaydı silmez.');
        if ($rows === []) {
            $this->info('Erişim logu kaydı bulunamadı.');
        } else {
            $this->table(
                ['Scope', 'Action', 'Retention class', 'Minimum protection', 'Total', 'Oldest', 'Newest', '>12 months', '>3 years'],
                $rows,
            );
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Return null when the table is missing; otherwise return aggregate-only rows.
     * Never select detail, user IDs, IP addresses or individual log records.
     */
    private function aggregate(
        string $table,
        string $scope,
        string $cutoff12Months,
        string $cutoff3Years,
        ?string $connection = null,
    ): ?array {
        $schema = $connection === null ? Schema::getFacadeRoot() : Schema::connection($connection);
        if (!$schema->hasTable($table)) {
            return null;
        }

        $query = $connection === null ? DB::table($table) : DB::connection($connection)->table($table);

        return $query
            ->select('action')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('MIN(created_at) as oldest')
            ->selectRaw('MAX(created_at) as newest')
            ->selectRaw('SUM(CASE WHEN created_at < ? THEN 1 ELSE 0 END) as older_than_12_months', [$cutoff12Months])
            ->selectRaw('SUM(CASE WHEN created_at < ? THEN 1 ELSE 0 END) as older_than_3_years', [$cutoff3Years])
            ->groupBy('action')
            ->orderBy('action')
            ->get()
            ->map(function ($row) use ($scope): array {
                $action = (string) $row->action;
                if (in_array($action, config('privacy.destruction_actions', []), true)) {
                    $retentionClass = 'destruction_record';
                    $minimumProtection = 'En az '.(int) config('privacy.destruction_minimum_years', 3).' yıl';
                } elseif (in_array($action, config('privacy.operational_audit_actions', []), true)) {
                    $retentionClass = 'operational_audit_review';
                    $minimumProtection = 'Politika kararı bekliyor';
                } else {
                    $retentionClass = 'access_event_policy_pending';
                    $minimumProtection = 'Politika kararı bekliyor';
                }

                return [
                    $scope,
                    $action,
                    $retentionClass,
                    $minimumProtection,
                    (int) $row->total,
                    $row->oldest,
                    $row->newest,
                    (int) $row->older_than_12_months,
                    (int) $row->older_than_3_years,
                ];
            })
            ->all();
    }
}

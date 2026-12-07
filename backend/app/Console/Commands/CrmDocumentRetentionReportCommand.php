<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CrmDocumentRetentionReportCommand extends Command
{
    protected $signature = 'privacy:crm-document-retention-report {--tenant= : Limit report to one tenant ID}';
    protected $description = 'Show aggregate CRM document classification and retention review gaps without exposing file details';

    public function handle(): int
    {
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
                $tenantRows = $tenant->run(fn (): ?array => $this->aggregate('tenant:'.$tenant->id));
                if ($tenantRows === null) {
                    $failed = true;
                    $this->warn($tenant->id.': crm_documents tablosu bulunamadı');
                    continue;
                }
                $rows = array_merge($rows, $tenantRows);
            } catch (\Throwable $exception) {
                $failed = true;
                report($exception);
                $this->error($tenant->id.': belge saklama özeti alınamadı');
            }
        }

        if ($tenantFilter !== null && $tenantFilter !== '' && !$tenantFound) {
            $this->error('Tenant bulunamadı: '.$tenantFilter);
            return self::FAILURE;
        }

        $this->line('Bu rapor yalnızca toplu metaveri gösterir. Hiçbir dosyayı silmez, değiştirmez veya saklama süresi kararı vermez.');
        if ($rows === []) {
            $this->info('CRM belge kaydı bulunamadı.');
        } else {
            $this->table([
                'Scope', 'Document type', 'Total', 'Missing purpose', 'Missing legal basis',
                'Hold active', 'Hold unreviewed', 'Retention date missing', 'Retention date passed',
            ], $rows);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Return null when the table is missing; select aggregate counts only. */
    private function aggregate(string $scope): ?array
    {
        if (!Schema::hasTable('crm_documents')) {
            return null;
        }

        return DB::table('crm_documents')
            ->select('document_type')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN purpose IS NULL OR TRIM(purpose) = '' THEN 1 ELSE 0 END) as missing_purpose")
            ->selectRaw("SUM(CASE WHEN legal_basis IS NULL OR TRIM(legal_basis) = '' THEN 1 ELSE 0 END) as missing_legal_basis")
            ->selectRaw('SUM(CASE WHEN legal_hold = 1 THEN 1 ELSE 0 END) as active_legal_hold')
            ->selectRaw('SUM(CASE WHEN legal_hold IS NULL THEN 1 ELSE 0 END) as unreviewed_legal_hold')
            ->selectRaw('SUM(CASE WHEN retention_until IS NULL THEN 1 ELSE 0 END) as missing_retention_date')
            ->selectRaw('SUM(CASE WHEN retention_until < ? THEN 1 ELSE 0 END) as retention_date_passed', [now()->toDateString()])
            ->groupBy('document_type')
            ->orderBy('document_type')
            ->get()
            ->map(fn ($row): array => [
                $scope,
                $row->document_type,
                (int) $row->total,
                (int) $row->missing_purpose,
                (int) $row->missing_legal_basis,
                (int) $row->active_legal_hold,
                (int) $row->unreviewed_legal_hold,
                (int) $row->missing_retention_date,
                (int) $row->retention_date_passed,
            ])
            ->all();
    }
}

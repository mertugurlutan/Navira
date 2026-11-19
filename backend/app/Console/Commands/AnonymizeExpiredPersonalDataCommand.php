<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * KVKK retention: closed transfers older than the firm's data_retention_months lose
 * customer-identifying fields. Operational/financial figures stay for reporting.
 * Firms without a retention setting are skipped (and reported).
 */
class AnonymizeExpiredPersonalDataCommand extends Command
{
    protected $signature = 'privacy:anonymize {--dry-run : Only count}';
    protected $description = 'Anonymize customer personal data on closed transfers past each firm retention period';

    public const CLOSED = ['completed', 'cancelled', 'no_show'];

    public function handle(): int
    {
        $failed = false;
        foreach (Tenant::query()->cursor() as $tenant) {
            $months = $tenant->data_retention_months;
            if (!$months) {
                $this->warn("{$tenant->id}: saklama süresi tanımlı değil, atlandı");
                continue;
            }
            try {
                $count = $tenant->run(function () use ($months) {
                    $query = DB::table('jobs')->whereNull('anonymized_at')->whereIn('status', self::CLOSED)
                        ->where('pickup_at', '<', now('UTC')->subMonths($months));
                    if ($this->option('dry-run')) {
                        return $query->count();
                    }
                    return $query->update([
                        'customer_name' => 'Anonim',
                        'customer_phone' => null,
                        'customer_notice_channel' => null,
                        'customer_notice_consent_at' => null,
                        'flight_no' => null,
                        'notes' => null,
                        'uetds_note' => null,
                        'anonymized_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                });
                $this->line("{$tenant->id}: {$count} iş ".($this->option('dry-run') ? 'anonimleştirilecek' : 'anonimleştirildi')." ({$months} ay)");
            } catch (\Throwable $exception) {
                $failed = true;
                report($exception);
                $this->error("{$tenant->id}: anonimleştirme başarısız");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

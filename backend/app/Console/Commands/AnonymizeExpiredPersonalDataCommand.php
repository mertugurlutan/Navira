<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * KVKK retention: closed transfers older than the firm's data_retention_months lose
 * customer-identifying fields in both the job and its edit history.
 * Firms without a retention setting are skipped (and reported).
 */
class AnonymizeExpiredPersonalDataCommand extends Command
{
    protected $signature = 'privacy:anonymize {--dry-run : Only count}';
    protected $description = 'Anonymize customer personal data on closed transfers past each firm retention period';

    public const CLOSED = ['completed', 'cancelled', 'no_show'];

    /**
     * Values in edit-history snapshots that can identify a customer or reveal their
     * precise journey. Keep the field names and event metadata for auditability.
     */
    private const PERSONAL_FIELDS = [
        'customer_name',
        'customer_phone',
        'customer_notice_channel',
        'customer_notice_consent_at',
        'pickup_address',
        'pickup_lat',
        'pickup_lng',
        'dropoff_address',
        'dropoff_lat',
        'dropoff_lng',
        'flight_no',
        'notes',
        'uetds_note',
        'meeting_point',
        'greeter_note',
    ];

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

                    $anonymized = 0;
                    $query->select('id')->orderBy('id')->chunkById(500, function ($jobs) use (&$anonymized, $months) {
                        $jobIds = $jobs->pluck('id')->all();
                        DB::transaction(function () use ($jobIds, &$anonymized, $months) {
                            $now = now('UTC');
                            $updated = DB::table('jobs')->whereIn('id', $jobIds)
                                ->whereNull('anonymized_at')
                                ->update([
                                    'customer_name' => 'Anonim',
                                    'customer_phone' => null,
                                    // These columns are non-nullable; replace journey details with neutral placeholders.
                                    'pickup_address' => 'Anonim',
                                    'pickup_lat' => 0,
                                    'pickup_lng' => 0,
                                    'dropoff_address' => 'Anonim',
                                    'dropoff_lat' => 0,
                                    'dropoff_lng' => 0,
                                    'customer_notice_channel' => null,
                                    'customer_notice_consent_at' => null,
                                    'flight_no' => null,
                                    'notes' => null,
                                    'uetds_note' => null,
                                    'meeting_point' => null,
                                    'greeter_note' => null,
                                    'anonymized_at' => $now,
                                    'updated_at' => $now,
                                ]);

                            // GPS coordinates in status events are personal location data too.
                            // Preserve the event/audit metadata while removing precise coordinates.
                            DB::table('job_events')->whereIn('job_id', $jobIds)->update([
                                'lat' => null,
                                'lng' => null,
                            ]);

                            $this->anonymizeEditHistory($jobIds);
                            if ($updated > 0) {
                                DB::table('personal_data_access_logs')->insert([
                                    'user_id' => null,
                                    'action' => 'privacy_anonymize_jobs',
                                    'detail' => "retention_months:{$months}",
                                    'record_count' => $updated,
                                    'ip' => null,
                                    'created_at' => $now,
                                ]);
                            }
                            $anonymized += $updated;
                        });
                    });

                    $locationCutoff = now('UTC')->subMonths($months);
                    DB::transaction(function () use ($locationCutoff, $months): void {
                        $cleared = DB::table('drivers')
                            ->where(function ($query) use ($locationCutoff) {
                                $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $locationCutoff);
                            })
                            ->where(function ($query) {
                                $query->whereNotNull('last_lat')
                                    ->orWhereNotNull('last_lng')
                                    ->orWhereNotNull('last_seen_at');
                            })
                            ->update(['last_lat' => null, 'last_lng' => null, 'last_seen_at' => null]);

                        if ($cleared > 0) {
                            DB::table('personal_data_access_logs')->insert([
                                'user_id' => null,
                                'action' => 'privacy_anonymize_driver_locations',
                                'detail' => "retention_months:{$months}",
                                'record_count' => $cleared,
                                'ip' => null,
                                'created_at' => now('UTC'),
                            ]);
                        }
                    });

                    return $anonymized;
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

    /**
     * Redact only personal values in the JSON diff; retain field names, non-personal
     * changes, actor, timestamp and event rows so the audit trail remains useful.
     */
    private function anonymizeEditHistory(array $jobIds): void
    {
        DB::table('job_edit_events')->whereIn('job_id', $jobIds)
            ->select(['id', 'changes'])->orderBy('id')->get()
            ->each(function ($event): void {
                $changes = json_decode($event->changes, true, 512, JSON_THROW_ON_ERROR);
                $modified = $this->redactPersonalValues($changes);

                if ($modified) {
                    DB::table('job_edit_events')->where('id', $event->id)->update([
                        'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
                    ]);
                }
            });
    }

    /**
     * Redact personal fields recursively because some edit events store a nested
     * before/after snapshot (for example, operation metadata).
     */
    private function redactPersonalValues(array &$values): bool
    {
        $modified = false;

        foreach ($values as $field => &$value) {
            if (in_array($field, self::PERSONAL_FIELDS, true)) {
                $value = is_array($value) && (array_key_exists('from', $value) || array_key_exists('to', $value))
                    ? ['from' => null, 'to' => null]
                    : null;
                $modified = true;
                continue;
            }

            if (is_array($value) && $this->redactPersonalValues($value)) {
                $modified = true;
            }
        }

        unset($value);

        return $modified;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Models\Tenant;
use App\Services\ExpoPushService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CheckDriverDeparturesCommand extends Command
{
    protected $signature = 'jobs:check-driver-departures';
    protected $description = 'Remind drivers to confirm departure for upcoming transfers';

    public function handle(ExpoPushService $push): int
    {
        $now = Carbon::now('UTC');
        foreach (Tenant::query()->get() as $tenant) {
            if (!$tenant->isActive()) continue;
            tenancy()->initialize($tenant);
            try {
                $jobs = Job::query()->with('driver')
                    ->whereIn('status', ['assigned', 'accepted'])
                    ->whereNotNull('driver_id')
                    ->whereBetween('pickup_at', [$now->copy()->subMinutes(5), $now->copy()->addMinutes(30)])
                    ->get();

                foreach ($jobs as $job) {
                    $minutesUntilPickup = $now->diffInMinutes($job->pickup_at, false);
                    $type = $minutesUntilPickup > 10 ? 'departure_30m' : 'departure_10m';
                    $inserted = DB::table('job_reminders')->insertOrIgnore([
                        'job_id' => $job->id,
                        'target_user_id' => $job->driver?->user_id,
                        'created_by' => null,
                        'reminder_type' => $type,
                        'delivered' => false,
                        'attempted_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    if (!$inserted) continue;

                    $delivered = $push->remindDriver($job);
                    DB::table('job_reminders')->where('job_id', $job->id)->where('reminder_type', $type)
                        ->update(['delivered' => $delivered, 'updated_at' => now()]);
                    if (!$delivered) {
                        Log::warning('Automatic driver departure reminder was not accepted by Expo', [
                            'tenant' => $tenant->id, 'job_id' => $job->id, 'reminder_type' => $type,
                        ]);
                    }
                }
            } catch (\Throwable $exception) {
                report($exception);
                Log::error('Driver departure checks failed for tenant', ['tenant' => $tenant->id]);
            } finally {
                tenancy()->end();
            }
        }

        return self::SUCCESS;
    }
}

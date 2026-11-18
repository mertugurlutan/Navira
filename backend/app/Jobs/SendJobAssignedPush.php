<?php

namespace App\Jobs;

use App\Models\Job;
use App\Services\ExpoPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Push to the driver about a new/changed assignment. Queued so the operator's
 * request does not wait on Expo; QueueTenancyBootstrapper restores the firm DB.
 */
class SendJobAssignedPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [10, 60];

    public function __construct(public int $jobId)
    {
    }

    public function handle(ExpoPushService $push): void
    {
        $job = Job::with('driver')->find($this->jobId);
        if ($job?->driver_id) {
            $push->sendJobAssigned($job);
        }
    }
}

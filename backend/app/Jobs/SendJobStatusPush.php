<?php

namespace App\Jobs;

use App\Models\Job;
use App\Services\ExpoPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Deliver status changes to the opposite side of the operation. */
class SendJobStatusPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [10, 60];

    public function __construct(
        public int $jobId,
        public string $status,
        public string $audience,
    ) {
    }

    public function handle(ExpoPushService $push): void
    {
        if (!in_array($this->audience, ['staff', 'driver'], true)) return;

        $job = Job::with('driver')->find($this->jobId);
        if ($job) {
            $push->sendJobStatusChanged($job, $this->status, $this->audience);
        }
    }
}

<?php

namespace App\Jobs;

use App\Models\Job as TransferJob;
use App\Models\Tenant;
use App\Services\TwilioCustomerNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendCustomerStatusNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public string $tenantId, public int $jobId, public string $status) {}

    public function handle(TwilioCustomerNotificationService $service): void
    {
        $tenant = Tenant::find($this->tenantId);
        if (!$tenant) return;
        tenancy()->initialize($tenant);
        try {
            $job = TransferJob::find($this->jobId);
            if ($job) $service->sendForStatus($job, $this->status);
        } finally {
            tenancy()->end();
        }
    }
}

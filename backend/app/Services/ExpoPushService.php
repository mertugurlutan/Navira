<?php

namespace App\Services;

use App\Models\Job;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExpoPushService
{
    /** Queue the assignment push (see SendJobAssignedPush). */
    public function jobAssigned(Job $job): void
    {
        \App\Jobs\SendJobAssignedPush::dispatch((int) $job->id);
    }

    public function sendJobAssigned(Job $job): void
    {
        $this->sendToDriver($job, 'Yeni transfer atandı', $job->code.' · '.($job->pickup_at?->timezone(tenant('timezone') ?: 'Europe/Istanbul')->format('H:i') ?? ''), 'job_assigned');
    }

    public function remindDriver(Job $job): bool
    {
        return $this->sendToDriver(
            $job,
            'Transfer hatırlatması',
            $job->code.' · '.($job->pickup_at?->timezone(tenant('timezone') ?: 'Europe/Istanbul')->format('H:i') ?? '').' · yola çıktı durumunu güncelleyin.',
            'driver_reminder',
        );
    }

    private function sendToDriver(Job $job, string $title, string $body, string $type): bool
    {
        $userId = $job->driver?->user_id;
        if (!$userId) return false;
        $tokens = DB::table('device_tokens')->where('user_id', $userId)->pluck('token')->all();
        if (!$tokens) return false;

        $messages = array_map(fn (string $token) => [
            'to' => $token,
            'title' => $title,
            'body' => $body,
            'sound' => 'default',
            'priority' => 'high',
            'ttl' => 3600,
            'data' => [
                'type' => $type,
                'jobId' => $job->id,
                'pickupAt' => $job->pickup_at?->toISOString(),
            ],
        ], $tokens);

        $accepted = false;
        foreach (array_chunk($messages, 100) as $batch) {
            try {
                $request = Http::acceptJson()->timeout(8);
                if ($accessToken = config('services.expo_push.access_token')) {
                    $request = $request->withToken($accessToken);
                }
                $response = $request->post('https://exp.host/--/api/v2/push/send', $batch);
            } catch (\Throwable $exception) {
                Log::warning('Expo push send failed', ['exception' => $exception::class]);
                continue;
            }

            if (!$response->successful()) {
                Log::warning('Expo push service rejected the batch', ['status' => $response->status()]);
                continue;
            }

            foreach ($response->json('data', []) as $index => $ticket) {
                if (($ticket['status'] ?? null) === 'ok') $accepted = true;
                if (($ticket['status'] ?? null) === 'error' && ($ticket['details']['error'] ?? null) === 'DeviceNotRegistered' && isset($batch[$index]['to'])) {
                    DB::table('device_tokens')->where('token', $batch[$index]['to'])->delete();
                }
            }
        }
        return $accepted;
    }
}

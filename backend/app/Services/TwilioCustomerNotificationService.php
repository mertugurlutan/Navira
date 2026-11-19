<?php

namespace App\Services;

use App\Models\Job;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TwilioCustomerNotificationService
{
    private const STATUS_LABELS = [
        'assigned' => 'şoför atandı', 'on_the_way' => 'şoför yola çıktı',
        'arrived' => 'şoför alış noktasına ulaştı', 'picked_up' => 'yolculuk başladı',
        'completed' => 'transfer tamamlandı', 'cancelled' => 'transfer iptal edildi',
    ];

    public function sendForStatus(Job $job, string $status): void
    {
        if (!$job->customer_notice_consent_at || !$job->customer_notice_channel || !$job->customer_phone
            || !isset(self::STATUS_LABELS[$status])) return;

        $sid = config('services.twilio.account_sid');
        $secret = config('services.twilio.auth_token');
        $from = $job->customer_notice_channel === 'whatsapp'
            ? config('services.twilio.whatsapp_from') : config('services.twilio.sms_from');
        if (!$sid || !$secret || !$from) {
            Log::warning('Customer status notification skipped: Twilio is not configured.', ['job_id' => $job->id]);
            return;
        }

        $to = trim($job->customer_phone);
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/', $to)) {
            Log::warning('Customer status notification skipped: phone is not E.164.', ['job_id' => $job->id]);
            return;
        }

        $payload = ['From' => $from, 'To' => $job->customer_notice_channel === 'whatsapp' ? 'whatsapp:'.$to : $to];
        if ($job->customer_notice_channel === 'whatsapp') {
            $contentSid = config('services.twilio.whatsapp_content_sid');
            if (!$contentSid) {
                Log::warning('Customer WhatsApp notification skipped: approved content template is not configured.', ['job_id' => $job->id]);
                return;
            }
            $payload['ContentSid'] = $contentSid;
            $payload['ContentVariables'] = json_encode([
                '1' => $job->customer_name, '2' => $job->code, '3' => self::STATUS_LABELS[$status],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } else {
            $payload['Body'] = "Merhaba {$job->customer_name}, {$job->code} numaralı transferinizde durum: ".self::STATUS_LABELS[$status].'.';
        }

        $response = Http::asForm()->withBasicAuth($sid, $secret)->timeout(10)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", $payload);
        if (!$response->successful()) {
            Log::warning('Twilio customer status notification failed.', [
                'job_id' => $job->id, 'status_code' => $response->status(),
            ]);
        }
    }
}

<?php
namespace App\Jobs;

use App\Http\Controllers\Api\CrmAnnouncementController;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SendCrmAnnouncement implements ShouldQueue
{
    use Queueable;
    // Do not retry partially accepted sends and risk duplicate notifications.
    public int $tries = 1;
    public int $timeout = 60;
    public function __construct(public int $announcementId) {}
    public function handle(): void {
        $row = DB::table('crm_announcements')->where('id',$this->announcementId)->first();
        if (!$row || $row->status !== 'queued') return;
        if (!DB::table('crm_announcements')->where('id',$row->id)->where('status','queued')->update(['status'=>'processing','updated_at'=>now()])) return;
        $accepted = 0; $rejected = 0;
        $tokens = CrmAnnouncementController::recipients($row->audience)->distinct()->pluck('device_tokens.token');
        foreach ($tokens->chunk(100) as $batch) {
            $messages = $batch->map(fn ($token) => ['to'=>$token,'title'=>$row->title,'body'=>$row->body,'sound'=>'default','data'=>['type'=>'announcement']])->values()->all();
            try {
                $request = Http::acceptJson()->timeout(8);
                if ($token = config('services.expo_push.access_token')) $request = $request->withToken($token);
                $response = $request->post('https://exp.host/--/api/v2/push/send',$messages);
                $tickets = $response->successful() ? $response->json('data',[]) : [];
                foreach ($messages as $i => $message) {
                    if (($tickets[$i]['status'] ?? null) === 'ok') $accepted++; else $rejected++;
                    if (($tickets[$i]['details']['error'] ?? null) === 'DeviceNotRegistered') DB::table('device_tokens')->where('token',$message['to'])->delete();
                }
            } catch (\Throwable) { $rejected += count($messages); }
        }
        DB::table('crm_announcements')->where('id',$row->id)->update(['status'=>$accepted ? ($rejected ? 'partial' : 'accepted') : 'failed','accepted'=>$accepted,'rejected'=>$rejected,'updated_at'=>now()]);
    }
    public function failed(?\Throwable $exception): void {
        DB::table('crm_announcements')->where('id',$this->announcementId)->update(['status'=>'failed','updated_at'=>now()]);
    }
}

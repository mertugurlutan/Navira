<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendCrmAnnouncement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CrmAnnouncementController extends Controller
{
    public static function recipients(string $audience)
    {
        $query = DB::table('device_tokens')->join('users','users.id','=','device_tokens.user_id')->where('users.is_active',true);
        if ($audience !== 'all') $query->where('users.role',$audience);
        return $query;
    }
    public function index(Request $request) {
        abort_unless($request->user()->role === 'company_admin',403);
        $counts = [];
        foreach (['all','driver','operator','company_admin'] as $audience) $counts[$audience] = self::recipients($audience)->distinct()->count('device_tokens.user_id');
        return response()->json(['data'=>DB::table('crm_announcements')->orderByDesc('id')->limit(30)->get(),'recipients'=>$counts]);
    }
    public function store(Request $request) {
        abort_unless($request->user()->role === 'company_admin',403);
        $data = $request->validate(['audience'=>['required',Rule::in(['all','driver','operator','company_admin'])],'title'=>'required|string|max:120','body'=>'required|string|max:2000']);
        abort_unless(self::recipients($data['audience'])->exists(),422,'Bu grupta bildirim alabilen aktif kullanıcı bulunmuyor.');
        $id = DB::table('crm_announcements')->insertGetId($data+['created_by'=>$request->user()->id,'status'=>'queued','created_at'=>now(),'updated_at'=>now()]);
        try { SendCrmAnnouncement::dispatch($id); }
        catch (\Throwable $e) { DB::table('crm_announcements')->where('id',$id)->update(['status'=>'failed','updated_at'=>now()]); throw $e; }
        return response()->json(['data'=>['id'=>$id,'status'=>'queued']],202);
    }
}

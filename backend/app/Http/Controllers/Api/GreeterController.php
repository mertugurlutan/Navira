<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\{Job,User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class GreeterController extends Controller {
 private function staff(Request $r){abort_unless(in_array($r->user()->role,['company_admin','operator']),403);}
 public function users(Request $r){$this->staff($r);return response()->json(['data'=>User::where('role','greeter')->where('is_active',true)->get(['id','name'])]);}
 public function show(Request $r,int $id){$this->staff($r);return response()->json(['data'=>Job::findOrFail($id)->only(['greeter_user_id','meeting_point','greeter_note','greeted_at','greeter_status','greeter_accepted_at','greeter_absent_at'])]);}
 public function assign(Request $r,int $id){$this->staff($r);$d=$r->validate(['greeter_user_id'=>'present|nullable|integer','airport_arrival'=>'sometimes|boolean','meeting_point'=>'nullable|string|max:300','greeter_note'=>'nullable|string|max:1000']);
  return DB::transaction(function()use($d,$id){$j=Job::lockForUpdate()->findOrFail($id);abort_if(in_array($j->status,['completed','cancelled','no_show'])||in_array($j->greeter_status,['greeted','absent']),422,'Kapanmış karşılamada atama değiştirilemez.');
   if($d['greeter_user_id']){abort_unless(!empty($d['airport_arrival']),422,'Yalnız havalimanı geliş transferine karşılama atayın.');abort_unless(User::whereKey($d['greeter_user_id'])->where('role','greeter')->where('is_active',true)->exists(),422,'Aktif karşılama görevlisi seçin.');}
   unset($d['airport_arrival']);if($j->greeter_user_id!=$d['greeter_user_id']){$d['greeter_status']='pending';$d['greeter_accepted_at']=null;}$j->update($d);return response()->json(['data'=>$j->only(['greeter_user_id','meeting_point','greeter_note','greeted_at','greeter_status','greeter_accepted_at','greeter_absent_at'])]);});
 }
 public function index(Request $r){abort_unless($r->user()->role==='greeter',403);$d=$r->validate(['date'=>'nullable|date_format:Y-m-d','page'=>'nullable|integer|min:1']);$date=\Carbon\Carbon::parse($d['date']??now(tenant('timezone')?:'Europe/Istanbul')->toDateString(),tenant('timezone')?:'Europe/Istanbul');
  $p=Job::where('greeter_user_id',$r->user()->id)->where('request_pending',false)->whereNotIn('status',['cancelled','rejected','no_show'])->whereBetween('pickup_at',[$date->copy()->startOfDay()->utc(),$date->copy()->endOfDay()->utc()])->orderBy('pickup_at')->paginate(30,['id','code','pickup_at','pickup_address','flight_no','customer_name','customer_phone','pax_count','luggage_count','meeting_point','greeter_note','greeted_at','greeter_status','greeter_accepted_at','greeter_absent_at']);
  return response()->json(['data'=>$p->items(),'meta'=>['current_page'=>$p->currentPage(),'last_page'=>$p->lastPage(),'total'=>$p->total()]]);
 }
 public function greet(Request $r,int $id){
  abort_unless($r->user()->role==='greeter',403);
  $data=$r->validate(['status'=>'sometimes|required|in:accepted,greeted,absent']);$target=$data['status']??'greeted';
  return DB::transaction(function()use($r,$id,$target){
   $j=Job::where('greeter_user_id',$r->user()->id)->lockForUpdate()->findOrFail($id);
   if($j->greeter_status!==$target){
    abort_if($j->request_pending||in_array($j->status,['completed','cancelled','rejected','no_show']),422,'Bu işin karşılaması değiştirilemez.');
    $allowed=['pending'=>['accepted'],'accepted'=>['greeted','absent']];
    abort_unless(in_array($target,$allowed[$j->greeter_status]??[]),422,'Önce karşılamayı kabul edin. Tamamlanan karşılama değiştirilemez.');
    $field=['accepted'=>'greeter_accepted_at','greeted'=>'greeted_at','absent'=>'greeter_absent_at'][$target];
    $j->update(['greeter_status'=>$target,$field=>now()]);
   }
   return response()->json(['data'=>$j->fresh()->only(['id','greeter_status','greeter_accepted_at','greeted_at','greeter_absent_at'])]);
  });
 }
}

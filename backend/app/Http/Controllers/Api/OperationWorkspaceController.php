<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Job;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class OperationWorkspaceController extends Controller {
 private function staff(Request $r):void{abort_unless($r->user()->isStaff(),403);}
 public function index(Request $r){
  $this->staff($r);$d=$r->validate(['from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from','per_page'=>'nullable|integer|min:1|max:200']);
  $tz=tenant('timezone')?:'Europe/Istanbul';$start=Carbon::parse($d['from'],$tz);$end=Carbon::parse($d['to'],$tz);abort_if($start->diffInDays($end)>93,422,'En fazla 93 günlük aralık seçin.');
  $p=Job::with('driver.user:id,name')->whereBetween('pickup_at',[$start->startOfDay()->utc(),$end->endOfDay()->utc()])->orderBy('pickup_at')->paginate($d['per_page']??100);
  $rows=$p->getCollection()->map(function($j)use($r){$data=$j->toArray();if($r->user()->role==='company_admin')$data+= $j->only(['price','paid_amount','driver_fee','account_id','sale_currency','sale_amount','exchange_rate','driver_currency','sale_paid_amount']);return $data;});
  return response()->json(['data'=>$rows,'meta'=>['current_page'=>$p->currentPage(),'last_page'=>$p->lastPage(),'total'=>$p->total()]]);
 }
 public function metadata(Request $r,int $id){
  $this->staff($r);$d=$r->validate(['flight_no'=>'nullable|string|max:12|regex:/^[A-Za-z0-9 -]*$/','operation_group'=>'nullable|string|max:80','request_pending'=>'sometimes|boolean']);
  DB::transaction(function()use($r,$id,$d){$j=Job::lockForUpdate()->findOrFail($id);abort_if($j->anonymized_at,409,'Saklama süresi nedeniyle anonimleştirilmiş transfer değiştirilemez.');if(array_key_exists('request_pending',$d))abort_unless(!$j->driver_id&&$j->status==='created',409,'Yalnız atanmamış yeni işler talep olarak değiştirilebilir.');abort_if(($d['request_pending']??false)&&(float)$j->paid_amount>0,409,'Tahsilatlı iş talebe çevrilemez.');$before=$j->only(array_keys($d));$j->update($d);DB::table('job_edit_events')->insert(['job_id'=>$id,'actor_id'=>$r->user()->id,'changes'=>json_encode(['operation'=>['from'=>$before,'to'=>$d]]),'created_at'=>now()]);});return response()->json(['ok'=>true]);
 }
 public function assignGroup(Request $r){
  $this->staff($r);$d=$r->validate(['ids'=>'required|array|min:1|max:100','ids.*'=>'required|integer|distinct','driver_id'=>'required|integer|exists:drivers,id']);
  DB::transaction(function()use($r,$d){DB::table('users')->orderBy('id')->lockForUpdate()->first();foreach($d['ids'] as $id){$j=Job::lockForUpdate()->findOrFail($id);abort_if($j->driver_id||$j->request_pending||!in_array($j->status,['created','rejected']),409,'Plan değişmiş; listeyi yenileyin.');$sub=Request::create('/','POST',['driver_id'=>$d['driver_id']]);$sub->setUserResolver(fn()=>$r->user());app(JobController::class)->assign($sub,$id);}});return response()->json(['ok'=>true]);
 }
 public function accounting(Request $r){abort_unless($r->user()->role==='company_admin',403);return response()->json(\App\Services\AccountingSnapshot::make());}
}

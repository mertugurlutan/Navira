<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Job;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class DriverJobsController extends Controller {
 public function requestUetds(Request $r, int $id){
  $user=$r->user();abort_unless($user->role==='driver'&&$user->driver,403);
  return DB::transaction(function()use($user,$id){
   $job=Job::where('driver_id',$user->driver->id)->lockForUpdate()->findOrFail($id);
   abort_if($job->request_pending||!in_array($job->status,['accepted','on_the_way','arrived','picked_up','completed']),422,'Bu iş için bildirim talebi oluşturulamaz.');
   abort_if(in_array($job->uetds_status,['reported','not_required']),422,'Bu iş bildirildi veya bildirim gerektirmiyor.');
   if($job->uetds_status!=='pending')$job->update(['uetds_status'=>'pending','uetds_updated_by'=>$user->id,'uetds_note'=>'Şoför U-ETDS bildirim talebi oluşturdu. Resmî servise gönderilmedi.']);
   return response()->json(['data'=>$job->fresh(),'message'=>'Talep operasyon takibine kaydedildi. Resmî U-ETDS servisine gönderim yapılmadı.']);
  });
 }
 public function index(Request $r){
  $user=$r->user();abort_unless($user->role==='driver'&&$user->driver,403);
  if($user->currentAccessToken()?->name==='mobile'&&!DB::table('device_tokens')->where('user_id',$user->id)->exists())return response()->json(['code'=>'push_setup_required','message'=>'İşleri görüntülemek için bildirim kurulumunu tamamlayın.'],428);
  $d=$r->validate(['view'=>'required|in:today,upcoming,history,uetds','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','q'=>'nullable|string|max:120','status'=>'nullable|in:completed,cancelled,no_show','page'=>'nullable|integer|min:1','per_page'=>'nullable|integer|between:1,50']);
  $tz=tenant('timezone')?:'Europe/Istanbul';$today=now($tz)->startOfDay();$terminal=['completed','cancelled','no_show','rejected'];
  $query=Job::where('driver_id',$user->driver->id)->where('request_pending',false);
  if($d['view']==='today'){$start=$today->copy()->utc();$end=$today->copy()->endOfDay()->utc();$query->where(fn($q)=>$q->whereBetween('pickup_at',[$start,$end])->orWhere(fn($q)=>$q->where('pickup_at','<',$start)->whereNotIn('status',$terminal)));}
  elseif($d['view']==='uetds'){$query->whereIn('status',['accepted','on_the_way','arrived','picked_up','completed']);}
  else {
   $from=Carbon::parse($d['from']??($d['view']==='history'?$today->copy()->subDays(30)->toDateString():$today->copy()->addDay()->toDateString()),$tz)->startOfDay();
   $to=Carbon::parse($d['to']??($d['view']==='history'?$today->toDateString():$today->copy()->addDays(30)->toDateString()),$tz)->endOfDay();
   abort_if($from->gt($to)||$from->diffInDays($to)>366,422,'En fazla bir yıllık geçerli tarih aralığı seçin.');
   $query->whereBetween('pickup_at',[$from->utc(),$to->utc()]);
   if($d['view']==='history')$query->whereIn('status',$terminal);else $query->whereNotIn('status',$terminal)->where('pickup_at','>=',$today->copy()->addDay()->utc());
  }
  if(!empty($d['status']))$query->where('status',$d['status']);
  if(!empty($d['q'])){$term=$d['q'];$query->where(fn($q)=>$q->where('code','like',"%$term%")->orWhere('pickup_address','like',"%$term%")->orWhere('dropoff_address','like',"%$term%")->orWhere('customer_name','like',"%$term%"));}
  $total=(clone $query)->count();$completed=(clone $query)->where('status','completed')->count();$p=$query->orderBy('pickup_at',$d['view']==='history'?'desc':'asc')->orderBy('id')->paginate($d['per_page']??20);
  return response()->json(['data'=>$p->items(),'summary'=>['total'=>$total,'completed'=>$completed],'meta'=>['current_page'=>$p->currentPage(),'last_page'=>$p->lastPage(),'total'=>$p->total()],'today'=>$today->toDateString()]);
 }
}

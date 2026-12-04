<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Job;
use App\Services\CrmPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class CommercialController extends Controller {
 private function admin(Request $r):void {abort_unless($r->user()->role==='company_admin',403);}
 public static function rules():array {return [
  'account_id'=>['nullable','integer',Rule::exists('crm_records','id')->where('kind','accounts')],
  'pickup_region_id'=>['nullable','integer',Rule::exists('crm_records','id')->where('kind','regions')],
  'dropoff_region_id'=>['nullable','integer',Rule::exists('crm_records','id')->where('kind','regions')],
  'vehicle_category_id'=>['nullable','integer',Rule::exists('crm_records','id')->where('kind','vehicle-categories')],
  'sale_currency'=>'sometimes|in:TRY,USD,EUR,GBP','sale_amount'=>'nullable|numeric|min:0|max:99999999.99','exchange_rate'=>'sometimes|numeric|min:0.000001|max:999999','driver_currency'=>'sometimes|in:TRY,USD,EUR,GBP',
  'driver_fee'=>'sometimes|numeric|min:0|max:99999999.99','auto_price'=>'sometimes|boolean',
 ];}
 public function quote(Request $r){$this->admin($r);$data=$r->validate(self::rules()+['pickup_at'=>'required|date','pax_count'=>'required|integer|min:1|max:60']);return response()->json(['data'=>CrmPricing::quote($data)]);}
 public function jobs(Request $r){
  $this->admin($r);$q=Job::query()->orderByDesc('pickup_at');
  if($r->filled('q')){$term=mb_substr((string)$r->query('q'),0,120);$q->where(fn($q)=>$q->where('code','like',"%$term%")->orWhere('customer_name','like',"%$term%"));}
  if($r->filled('account_id'))$q->where('account_id',(int)$r->query('account_id'));
  $p=$q->paginate(25);$rows=$p->getCollection()->map(fn($j)=>$j->only(['id','code','customer_name','pickup_at','status','account_id','driver_id','pickup_region_id','dropoff_region_id','vehicle_category_id','driver_fee','auto_price','price','paid_amount','pax_count','sale_currency','sale_amount','exchange_rate','driver_currency','sale_paid_amount']));
  return response()->json(['data'=>$rows,'meta'=>['total'=>$p->total(),'current_page'=>$p->currentPage(),'last_page'=>$p->lastPage()]]);
 }
 public function updateJob(Request $r,int $id){
  $this->admin($r);$data=$r->validate(self::rules()+['price'=>'nullable|numeric|min:0|max:99999999.99']);
  $job=DB::transaction(function()use($r,$id,$data){
   DB::table('users')->orderBy('id')->lockForUpdate()->first();
   $job=Job::lockForUpdate()->findOrFail($id);
   if($job->account_id && array_key_exists('account_id',$data) && $data['account_id']!=$job->account_id && ((float)$job->paid_amount>0||(float)$job->sale_paid_amount>0))throw ValidationException::withMessages(['account_id'=>'Tahsilat yapılmış transferin carisi değiştirilemez.']);
   if(((float)$job->paid_amount>0||(float)$job->sale_paid_amount>0) && (($data['sale_currency']??$job->sale_currency)!==$job->sale_currency || (float)($data['exchange_rate']??$job->exchange_rate)!==(float)$job->exchange_rate))throw ValidationException::withMessages(['sale_currency'=>'Tahsilatlı işin para birimi veya kuru değiştirilemez.']);
   if($job->status==='completed' && ($data['driver_currency']??$job->driver_currency)!==$job->driver_currency)throw ValidationException::withMessages(['driver_currency'=>'Tamamlanan işin hakediş dövizi değiştirilemez.']);
   $data=\App\Services\CommercialMoney::normalize($data,$job->getAttributes());
   if(array_key_exists('price',$data) && (float)$data['price']<(float)$job->paid_amount)throw ValidationException::withMessages(['price'=>'Fiyat tahsilatın altına indirilemez.']);
   if(isset($data['driver_fee']) && (float)$data['driver_fee']!==(float)$job->driver_fee && $job->status==='completed')throw ValidationException::withMessages(['driver_fee'=>'Tamamlanmış işin hakedişi değiştirilemez; düzeltme için şoför hareketi girin.']);
   if((float)$data['sale_amount']<\App\Services\CommercialMoney::paidForeign($job))throw ValidationException::withMessages(['sale_amount'=>'Satış bedeli döviz tahsilatının altına indirilemez.']);
   $changes=[];foreach($data as $k=>$v)if($job->$k!=$v)$changes[$k]=['from'=>$job->$k,'to'=>$v];
   $job->update($data);
   if($changes)DB::table('job_finance_events')->insert(['job_id'=>$id,'actor_id'=>$r->user()->id,'changes'=>json_encode($changes),'created_at'=>now(),'updated_at'=>now()]);
   return $job;
  });return response()->json(['data'=>$job->only(array_keys(self::rules()+['price'=>null]))]);
 }
 public static function driverBalances(int $id,string $currency='TRY'):array {
  $earned=(int)round((float)Job::where('driver_id',$id)->where('driver_currency',$currency)->where('status','completed')->sum('driver_fee')*100);
  $cash=0;$payout=0;
  foreach(DB::table('crm_ledger')->where('currency',$currency)->where('driver_id',$id)->whereNull('reversed_at')->get() as $e){$c=(int)round($e->amount*100);if($e->type==='driver_collection')$cash+=$c;if($e->type==='driver_handover')$cash-=$c;if($e->type==='driver_payout')$payout+=$c;if($e->type==='driver_earning')$earned+=$c;}
  return ['earned'=>$earned/100,'paid'=>$payout/100,'balance'=>($earned-$payout)/100,'cash_held'=>$cash/100];
 }
 public function ledger(Request $r){
  $this->admin($r);$filters=$r->validate(['currency'=>'nullable|in:TRY,USD,EUR,GBP','account_id'=>'nullable|integer|exists:crm_records,id','driver_id'=>'nullable|integer|exists:drivers,id']);
  $currency=$filters['currency']??'TRY';unset($filters['currency']);
  $q=DB::table('crm_ledger')->where('currency',$currency)->orderByDesc('id');foreach($filters as $k=>$v)if($v)$q->where($k,$v);
  $p=$q->paginate(25);$summary=['currency'=>$currency,'cash_in'=>0,'cash_out'=>0,'receivable'=>0];
  $all=(clone $q)->whereNull('reversed_at')->get();
  foreach($all as $e){if(in_array($e->type,['receipt','driver_handover']))$summary['cash_in']+=(float)$e->amount;if(in_array($e->type,['payment','driver_payout']))$summary['cash_out']+=(float)$e->amount;}
  $legacyJobs=Job::where('sale_currency',$currency);
  foreach($filters as $k=>$v)if($v)$legacyJobs->where($k,$v);
  $legacy=0;
  foreach($legacyJobs->where('paid_amount','>',0)->get(['id','paid_amount','sale_paid_amount','sale_currency','exchange_rate']) as $j){
   $journal=DB::table('crm_ledger')->where('job_id',$j->id)->whereNull('reversed_at')->whereIn('type',['receipt','driver_collection'])->sum('amount');
   $legacy+=max(0,\App\Services\CommercialMoney::paidForeign($j)-(float)$journal);
  }
  $summary['legacy_received']=$legacy;$summary['cash_in']+=$legacy;
  $statement=[];
  if(!empty($filters['account_id'])){
   foreach(Job::where('sale_currency',$currency)->where('account_id',$filters['account_id'])->orderBy('pickup_at')->get() as $j){$charge=($j->status==='cancelled'||$j->request_pending)?0:(float)$j->sale_amount;$summary['receivable']+=$charge-\App\Services\CommercialMoney::paidForeign($j);$statement[]=['date'=>$j->pickup_at->toDateString(),'description'=>$j->code.' · '.$j->customer_name,'debit'=>$charge,'credit'=>\App\Services\CommercialMoney::paidForeign($j)];}
   foreach(DB::table('crm_job_partners as p')->join('jobs as j','j.id','=','p.job_id')->where('p.account_id',$filters['account_id'])->where('p.currency',$currency)->where('j.request_pending',false)->where('j.status','!=','cancelled')->select('p.*','j.code')->get() as $partner){$summary['receivable']-=(float)$partner->amount;$statement[]=['date'=>substr($partner->created_at,0,10),'description'=>$partner->code.' · Hizmet bedeli','debit'=>0,'credit'=>(float)$partner->amount];}
   foreach($all as $e){if($e->job_id || in_array($e->type,['driver_handover','driver_payout','driver_earning']))continue;$debit=in_array($e->type,['receivable','payment'])?(float)$e->amount:0;$credit=in_array($e->type,['payable','receipt'])?(float)$e->amount:0;$summary['receivable']+=$debit-$credit;$statement[]=['date'=>$e->occurred_on,'description'=>$e->note ?: $e->type,'debit'=>$debit,'credit'=>$credit];}
   usort($statement,fn($a,$b)=>strcmp($a['date'],$b['date']));
  }
  $driver=!empty($filters['driver_id'])?self::driverBalances((int)$filters['driver_id'],$currency):null;
  return response()->json(['data'=>$p->items(),'summary'=>$summary,'statement'=>$statement,'driver'=>$driver,'meta'=>['total'=>$p->total(),'current_page'=>$p->currentPage(),'last_page'=>$p->lastPage()]]);
 }
 public function entry(Request $r){
  $this->admin($r);$data=$r->validate([
   'partner_id'=>'nullable|integer|exists:crm_job_partners,id','account_id'=>self::rules()['account_id'],'driver_id'=>'nullable|integer|exists:drivers,id','job_id'=>'nullable|integer|exists:jobs,id',
   'currency'=>'sometimes|in:TRY,USD,EUR,GBP','reference'=>'nullable|string|max:120','invoice_number'=>'nullable|string|max:120',
   'type'=>'required|in:receivable,payable,receipt,payment,driver_earning,driver_collection,driver_handover,driver_payout',
   'amount'=>'required|numeric|min:0.01|max:99999999.99','method'=>'required|in:cash,bank,card,other','occurred_on'=>'required|date_format:Y-m-d','note'=>'required|string|max:500','request_key'=>'required|string|max:80',
  ]);
  $data['currency']=$data['currency']??'TRY';

  $id=DB::transaction(function()use($r,$data){
   // One tenant-wide lock serializes balances and duplicate submissions.
   DB::table('users')->orderBy('id')->lockForUpdate()->first();
   $existing=DB::table('crm_ledger')->where('request_key',$data['request_key'])->first();if($existing){foreach($data as $k=>$v){if($k==='account_id' && empty($v) && !empty($data['job_id']))continue;abort_if((string)$existing->$k!==(string)$v && !(is_numeric($existing->$k)&&is_numeric($v)&&(float)$existing->$k===(float)$v),409,'Aynı işlem anahtarı farklı veriyle kullanıldı.');}return $existing->id;}
   if(!empty($data['partner_id'])){
    if($data['type']!=='payment'||!empty($data['job_id'])||!empty($data['driver_id']))throw ValidationException::withMessages(['partner_id'=>'Hizmet ödemesi ayrı bir cari ödeme hareketidir.']);
    $partner=DB::table('crm_job_partners')->where('id',$data['partner_id'])->first();$job=Job::findOrFail($partner->job_id);
    if($job->request_pending||$job->status==='cancelled')throw ValidationException::withMessages(['partner_id'=>'İptal veya onaysız işe hizmet ödemesi yapılamaz.']);
    if((int)($data['account_id']??0)!==(int)$partner->account_id||$data['currency']!==$partner->currency)throw ValidationException::withMessages(['account_id'=>'Hizmet carisi ve para birimi eşleşmeli.']);
    $paid=DB::table('crm_ledger')->where('partner_id',$partner->id)->whereNull('reversed_at')->sum('amount');
    if(round(($paid+$data['amount'])*100)>round($partner->amount*100))throw ValidationException::withMessages(['amount'=>'Ödeme hizmetin kalan bedelini aşamaz.']);
   }
   if(in_array($data['type'],['driver_collection','driver_handover']) && $data['method']!=='cash')throw ValidationException::withMessages(['method'=>'Şoför nakit işlemlerinde ödeme yöntemi nakit olmalı.']);
   $driverType=str_starts_with($data['type'],'driver_');
   if($driverType && empty($data['driver_id']))throw ValidationException::withMessages(['driver_id'=>'Şoför seçin.']);
   if(!$driverType && empty($data['account_id']))throw ValidationException::withMessages(['account_id'=>'Cari seçin.']);
   if(!empty($data['job_id']) && !in_array($data['type'],['receipt','driver_collection']))throw ValidationException::withMessages(['job_id'=>'Transfer bağlantısı yalnız tahsilatta kullanılabilir.']);
   if($data['type']==='driver_collection' && empty($data['job_id']))throw ValidationException::withMessages(['job_id'=>'Tahsil edilen transferi seçin.']);
   if(!empty($data['driver_id'])){
    $balances=self::driverBalances((int)$data['driver_id'],$data['currency']);
    if($data['type']==='driver_handover' && $data['amount']>$balances['cash_held'])throw ValidationException::withMessages(['amount'=>'Teslim tutarı şofördeki nakdi aşamaz.']);
    if($data['type']==='driver_payout' && $data['amount']>$balances['balance'])throw ValidationException::withMessages(['amount'=>'Ödeme kalan hakedişi aşamaz.']);
   }
   if(!empty($data['job_id'])){
    $j=Job::lockForUpdate()->findOrFail($data['job_id']);
    if($j->request_pending)throw ValidationException::withMessages(['job_id'=>'Önce talebi onaylayın.']);
    if($j->status==='cancelled')throw ValidationException::withMessages(['job_id'=>'İptal edilmiş transfere tahsilat girilemez.']);
    if(!empty($data['account_id']) && (int)$j->account_id!==(int)$data['account_id'])throw ValidationException::withMessages(['account_id'=>'Transfer farklı bir cariye ait.']);
    if($data['type']==='driver_collection' && (int)$j->driver_id!==(int)$data['driver_id'])throw ValidationException::withMessages(['driver_id'=>'Transfer bu şoföre ait değil.']);
    if($data['currency']!==$j->sale_currency)throw ValidationException::withMessages(['currency'=>'Tahsilat transferin satış para biriminde olmalıdır.']);
    $remaining=round((float)$j->sale_amount-\App\Services\CommercialMoney::paidForeign($j),2);
    $data['base_amount']=max(0,round(round((\App\Services\CommercialMoney::paidForeign($j)+(float)$data['amount'])*(float)$j->exchange_rate,2)-(float)$j->paid_amount,2));
    if((int)round($data['amount']*100)===(int)round($remaining*100))$data['base_amount']=round($j->price-$j->paid_amount,2);
    if((int)round($data['amount']*100)>(int)round($remaining*100))throw ValidationException::withMessages(['amount'=>'Tahsilat kalan transfer tutarını aşamaz.']);
    $data['account_id']=$j->account_id;$j->update(['paid_amount'=>round($j->paid_amount+$data['base_amount'],2),'sale_paid_amount'=>round(\App\Services\CommercialMoney::paidForeign($j)+$data['amount'],2),'payment_method'=>$data['method']]);
   }
   return DB::table('crm_ledger')->insertGetId($data+['created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
  });return response()->json(['data'=>['id'=>$id]],201);
 }
 public function reverse(Request $r,int $id){
  $this->admin($r);$data=$r->validate(['note'=>'required|string|max:500']);
  DB::transaction(function()use($id,$data){
   DB::table('users')->orderBy('id')->lockForUpdate()->first();$e=DB::table('crm_ledger')->where('id',$id)->lockForUpdate()->first();abort_unless($e,404);abort_if($e->reversed_at,409,'Hareket zaten ters çevrilmiş.');
   if($e->driver_id){$b=self::driverBalances($e->driver_id,$e->currency);if($e->type==='driver_collection' && $e->amount>$b['cash_held'])throw ValidationException::withMessages(['note'=>'Önce bu tahsilatın nakit teslimini geri alın.']);if($e->type==='driver_earning' && $e->amount>$b['balance'])throw ValidationException::withMessages(['note'=>'Önce ilgili hakediş ödemesini geri alın.']);}
   if($e->job_id){$j=Job::lockForUpdate()->findOrFail($e->job_id);abort_if($j->paid_amount<($e->base_amount??$e->amount),409,'Transfer tahsilatı farklı bir işlemle değiştirilmiş.');$j->update(['paid_amount'=>round($j->paid_amount-($e->base_amount??$e->amount),2),'sale_paid_amount'=>round(\App\Services\CommercialMoney::paidForeign($j)-$e->amount,2)]);}
   DB::table('crm_ledger')->where('id',$id)->update(['reversed_at'=>now(),'reversal_note'=>$data['note'],'updated_at'=>now()]);
  });return response()->json(['ok'=>true]);
 }
}

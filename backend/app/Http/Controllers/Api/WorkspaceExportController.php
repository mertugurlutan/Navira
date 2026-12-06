<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Job;
use App\Services\Workbook;
use App\Support\PersonalDataLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
class WorkspaceExportController extends Controller {
 public function export(Request $r,string $kind){
  abort_unless($r->user()->isStaff(),403);abort_unless(in_array($kind,['greeters','payments','operations']),404);$admin=$r->user()->role==='company_admin';if($kind==='payments')abort_unless($admin,403);
  $d=$r->validate(['from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from']);$tz=tenant('timezone')?:'Europe/Istanbul';$start=Carbon::parse($d['from'],$tz);$end=Carbon::parse($d['to'],$tz);abort_if($start->diffInDays($end)>93,422,'En fazla 93 günlük aralık seçin.');$jobs=Job::with('driver.user')->whereBetween('pickup_at',[$start->startOfDay()->utc(),$end->endOfDay()->utc()])->orderBy('pickup_at')->get();abort_if($jobs->count()>10000,422,'Aralığı daraltın; en fazla 10.000 iş dışa aktarılır.');
  $partners=DB::table('crm_job_partners as p')->join('crm_records as a','a.id','=','p.account_id')->whereIn('job_id',$jobs->pluck('id'))->select('p.*','a.name')->get();$vehicles=DB::table('vehicles')->pluck('plate','id');
  $sheets=[];if($kind!=='payments'){$headers=['Kod','Tarih / saat','Uçuş','Alış','Varış','Yolcu','Telefon','Kişi','Şoför','Plaka','Tedarikçi','Karşılamacı','Durum'];$rows=[];foreach($jobs as $j){$p=$partners->where('job_id',$j->id);$greeter=$p->firstWhere('role','greeter');if($kind==='greeters'&&($j->status==='cancelled'||$j->request_pending))continue;$rows[]=[$j->code,$j->pickup_at->timezone($tz)->format('d.m.Y H:i'),$j->flight_no,$j->pickup_address,$j->dropoff_address,$j->customer_name,$j->customer_phone,(int)$j->pax_count,$j->driver?->user?->name,$vehicles[$j->vehicle_id]??'', $p->firstWhere('role','supplier')?->name,$greeter?->name??'Atanmadı',$j->status];}$sheets[]=['name'=>$kind==='greeters'?'Karşılama listesi':'Operasyonlar','headers'=>$headers,'rows'=>$rows];}
  else {
   $ledger=DB::table('crm_ledger as l')->leftJoin('crm_records as a','a.id','=','l.account_id')->leftJoin('drivers as d','d.id','=','l.driver_id')->leftJoin('users as u','u.id','=','d.user_id')->whereBetween('occurred_on',[$d['from'],$d['to']])->whereNull('reversed_at')->whereIn('type',['payment','driver_payout'])->select('l.*','a.name as account_name','u.name as driver_name')->orderBy('occurred_on')->get();
   foreach(['TRY','USD','EUR','GBP'] as $currency){$rows=$ledger->where('currency',$currency)->map(fn($e)=>[$e->occurred_on,$e->account_name,$e->driver_name,(float)$e->amount,$e->currency,$e->method,$e->note,$e->reference,$e->invoice_number])->values()->all();$sheets[]=['name'=>$currency.' Ödemeler','headers'=>['Tarih','Cari','Şoför','Tutar','Para birimi','Yöntem','Açıklama','Referans','Fatura'],'rows'=>$rows];}
   $due=[];foreach(\App\Services\AccountingSnapshot::make()['obligations'] as $o){if($o['type']!=='payable')continue;$due[]=[$o['account_name'],$o['driver_id'],$o['note'],(float)$o['amount'],$o['currency']];}$sheets[]=['name'=>'Güncel kalan borçlar','headers'=>['Cari','Şoför ID','Açıklama','Kalan','Para birimi'],'rows'=>$due];
  }
  $exportedCount=array_sum(array_map(fn($sheet)=>count($sheet['rows']),$sheets));
  $path=Workbook::create($sheets);
  PersonalDataLog::record($r, 'workspace_export', $exportedCount, 'kind:'.$kind.';from:'.$d['from'].';to:'.$d['to']);
  return response()->download($path,$kind.'-'.$d['from'].'.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Cache-Control'=>'no-store'])->deleteFileAfterSend(true);
 }
}

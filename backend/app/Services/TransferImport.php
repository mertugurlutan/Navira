<?php
namespace App\Services;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
class TransferImport {
 public static function read(UploadedFile $file):array {
  $extension=strtolower($file->getClientOriginalExtension());$rows=[];
  if($extension==='csv'){
   $handle=fopen($file->getRealPath(),'r');$line=fgets($handle);rewind($handle);$delimiter=substr_count($line,';')>substr_count($line,',')?';':',';
   while(($row=fgetcsv($handle,0,$delimiter))!==false){if(count($rows)>500)break;if(array_filter($row,fn($v)=>$v!==null&&$v!==''))$rows[]=$row;}fclose($handle);
  }elseif($extension==='xlsx'){
   $zip=new \ZipArchive();if($zip->open($file->getRealPath())!==true)throw ValidationException::withMessages(['file'=>'Geçersiz XLSX dosyası.']);
   try{
    $read=function($name)use($zip){$stat=$zip->statName($name);if(!$stat)return null;if($stat['size']>10*1024*1024)throw ValidationException::withMessages(['file'=>'Excel içeriği çok büyük.']);$xml=$zip->getFromName($name);if(str_contains($xml,'<!DOCTYPE')||str_contains($xml,'<!ENTITY'))throw ValidationException::withMessages(['file'=>'Geçersiz XML.']);$old=libxml_use_internal_errors(true);$doc=simplexml_load_string($xml,\SimpleXMLElement::class,LIBXML_NONET);libxml_use_internal_errors($old);if($doc===false)throw ValidationException::withMessages(['file'=>'Excel okunamadı.']);return $doc;};
    $strings=[];$shared=$read('xl/sharedStrings.xml');if($shared)foreach($shared->si as $si){$value='';foreach($si->xpath('.//*[local-name()="t"]') as $text)$value.=(string)$text;$strings[]=$value;}
    $sheet=$read('xl/worksheets/sheet1.xml');if(!$sheet)throw ValidationException::withMessages(['file'=>'İlk çalışma sayfası bulunamadı.']);
    foreach($sheet->sheetData->row as $r){$row=[];foreach($r->c as $c){preg_match('/^[A-Z]+/',(string)$c['r'],$m);$col=0;foreach(str_split($m[0]??'A') as $char)$col=$col*26+ord($char)-64;$type=(string)$c['t'];$value=$type==='s'?($strings[(int)$c->v]??''):($type==='inlineStr'?(string)$c->is->t:(string)$c->v);$row[$col-1]=$value;}if($row){$rows[]=array_replace(array_fill(0,max(array_keys($row))+1,''),$row);}if(count($rows)>501)break;}
   }finally{$zip->close();}
  }else throw ValidationException::withMessages(['file'=>'CSV veya XLSX seçin.']);
  if(count($rows)<2||count($rows)>501)throw ValidationException::withMessages(['file'=>'Dosya başlık dışında 1–500 satır içermeli.']);
  $headers=array_map(fn($h)=>trim(ltrim((string)$h,"\xEF\xBB\xBF")),array_shift($rows));
  if(count(array_unique($headers))!==count($headers))throw ValidationException::withMessages(['file'=>'Başlık sütunları tekrarlanmamalı.']);
  $result=[];$errors=[];
  $rules=['import_key'=>'required|string|max:120','customer_name'=>'required|string|max:120','customer_phone'=>'nullable|string|max:40','pickup_address'=>'required|string|max:255','dropoff_address'=>'required|string|max:255','pickup_lat'=>'required|numeric|between:-90,90','pickup_lng'=>'required|numeric|between:-180,180','dropoff_lat'=>'required|numeric|between:-90,90','dropoff_lng'=>'required|numeric|between:-180,180','pickup_at'=>'required|date','deadline_at'=>'required|date|after:pickup_at','pax_count'=>'required|integer|min:1|max:60','price'=>'nullable|numeric|min:0|max:99999999.99','status'=>'required|in:created,completed,cancelled'];
  $keys=[];
  foreach($rows as $i=>$row){$d=[];foreach($headers as $n=>$key)if(isset($rules[$key]))$d[$key]=($row[$n]??'')===''?null:trim((string)$row[$n]);$v=Validator::make($d,$rules);if($v->fails()){$errors[]=['row'=>$i+2,'message'=>$v->errors()->first()];continue;}if(isset($keys[$d['import_key']])){$errors[]=['row'=>$i+2,'message'=>'Dosyada aynı aktarım anahtarı tekrarlanıyor.'];continue;}$keys[$d['import_key']]=true;$result[]=$v->validated();}
  return ['rows'=>$result,'errors'=>$errors];
 }
}

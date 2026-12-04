<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('jobs',function(Blueprint $t){$t->boolean('request_pending')->default(false);$t->string('operation_group',80)->nullable();});
  Schema::table('crm_ledger',function(Blueprint $t){$t->string('currency',3)->default('TRY');$t->string('reference',120)->nullable();$t->string('invoice_number',120)->nullable();});
 }
 public function down():void{Schema::table('jobs',fn(Blueprint $t)=>$t->dropColumn(['request_pending','operation_group']));Schema::table('crm_ledger',fn(Blueprint $t)=>$t->dropColumn(['currency','reference','invoice_number']));}
};

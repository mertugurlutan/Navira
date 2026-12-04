<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('crm_operation_plans',function(Blueprint $t){$t->id();$t->date('date_from');$t->date('date_to');$t->unsignedInteger('revision')->default(1);$t->json('groups');$t->json('settings');$t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();$t->unique(['date_from','date_to']);});
  Schema::create('crm_job_partners',function(Blueprint $t){$t->id();$t->foreignId('job_id')->constrained('jobs')->restrictOnDelete();$t->string('role',20);$t->foreignId('account_id')->constrained('crm_records')->restrictOnDelete();$t->decimal('amount',12,2)->default(0);$t->string('currency',3)->default('TRY');$t->text('note')->nullable();$t->timestamps();$t->unique(['job_id','role']);});
  Schema::table('jobs',function(Blueprint $t){$t->string('sale_currency',3)->default('TRY');$t->decimal('sale_amount',12,2)->nullable();$t->decimal('exchange_rate',14,6)->default(1);$t->string('driver_currency',3)->default('TRY');});
  DB::table('jobs')->update(['sale_amount'=>DB::raw('price')]);
  Schema::table('crm_ledger',function(Blueprint $t){$t->foreignId('partner_id')->nullable()->constrained('crm_job_partners')->restrictOnDelete();$t->decimal('base_amount',12,2)->nullable();});
  DB::table('crm_ledger')->update(['base_amount'=>DB::raw('amount')]);
 }
 public function down():void{Schema::table('crm_ledger',function(Blueprint $t){$t->dropForeign(['partner_id']);$t->dropColumn(['partner_id','base_amount']);});Schema::table('jobs',fn(Blueprint $t)=>$t->dropColumn(['sale_currency','sale_amount','exchange_rate','driver_currency']));Schema::dropIfExists('crm_job_partners');Schema::dropIfExists('crm_operation_plans');}
};

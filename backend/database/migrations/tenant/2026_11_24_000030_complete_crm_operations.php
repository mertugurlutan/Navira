<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('jobs',function(Blueprint $t){
   $t->foreignId('account_id')->nullable()->constrained('crm_records')->restrictOnDelete();
   $t->foreignId('pickup_region_id')->nullable()->constrained('crm_records')->restrictOnDelete();
   $t->foreignId('dropoff_region_id')->nullable()->constrained('crm_records')->restrictOnDelete();
   $t->foreignId('vehicle_category_id')->nullable()->constrained('crm_records')->restrictOnDelete();
   $t->decimal('driver_fee',12,2)->default(0); $t->boolean('auto_price')->default(false);
   $t->string('import_key',120)->nullable()->unique();
  });
  Schema::create('crm_ledger',function(Blueprint $t){
   $t->id(); $t->foreignId('account_id')->nullable()->constrained('crm_records')->restrictOnDelete();
   $t->foreignId('driver_id')->nullable()->constrained('drivers')->restrictOnDelete();
   $t->foreignId('job_id')->nullable()->constrained('jobs')->restrictOnDelete();
   $t->string('type',30);$t->decimal('amount',12,2);$t->string('method',20)->default('cash');
   $t->date('occurred_on');$t->string('note',500)->nullable();$t->foreignId('created_by')->constrained('users');
   $t->timestamp('reversed_at')->nullable();$t->string('reversal_note',500)->nullable();
   $t->string('request_key',80)->unique();$t->timestamps();
  });
  Schema::create('crm_documents',function(Blueprint $t){
   $t->id();$t->string('entity',30);$t->unsignedBigInteger('entity_id');$t->string('title',120);
   $t->string('path');$t->string('filename');$t->string('mime',100);$t->unsignedInteger('size');
   $t->date('expires_on')->nullable();$t->timestamps();$t->index(['entity','entity_id']);
  });
  Schema::create('crm_alerts',function(Blueprint $t){
   $t->id();$t->string('key',160)->unique();$t->string('title');$t->date('expires_on');$t->string('entity',30);$t->unsignedBigInteger('entity_id');$t->timestamp('resolved_at')->nullable();$t->timestamps();
  });
 }
 public function down(): void {
  Schema::dropIfExists('crm_alerts');Schema::dropIfExists('crm_documents');Schema::dropIfExists('crm_ledger');
  Schema::table('jobs',function(Blueprint $t){foreach(['account_id','pickup_region_id','dropoff_region_id','vehicle_category_id'] as $f)$t->dropConstrainedForeignId($f);$t->dropColumn(['driver_fee','auto_price','import_key']);});
 }
};

<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('crm_service_settings',function(Blueprint $t){$t->string('service',30)->primary();$t->text('encrypted_config');$t->timestamps();});}
 public function down():void{Schema::dropIfExists('crm_service_settings');}
};

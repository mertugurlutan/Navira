<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('crm_announcements', function (Blueprint $t) {
            $t->id(); $t->string('audience',30); $t->string('title',120); $t->text('body');
            $t->string('status',30)->default('queued');
            $t->unsignedInteger('accepted')->default(0); $t->unsignedInteger('rejected')->default(0);
            $t->unsignedBigInteger('created_by'); $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('crm_announcements'); }
};

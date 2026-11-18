<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// MERKEZİ veritabanı: firma kayıtları. (stancl/tenancy'nin yayınladığı tenants migration'ının yerine geçer.)
return new class extends Migration {
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();              // firma kodu: akdeniz, lara ...
            $t->string('name');
            $t->string('status')->default('trial');   // trial | active | suspended
            $t->string('plan')->default('basic');
            $t->timestamp('trial_ends_at')->nullable();
            $t->unsignedInteger('max_drivers')->default(10);
            $t->string('timezone')->default('Europe/Istanbul');
            $t->timestamps();
            $t->json('data')->nullable();             // stancl/tenancy'nin ek alan sütunu
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};

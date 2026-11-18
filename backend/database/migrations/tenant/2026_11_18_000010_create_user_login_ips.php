<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Web sign-in IPs of staff users (max 2 per user, first come first served; admin can reset).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_login_ips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 45);
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->unique(['user_id', 'ip']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_login_ips');
    }
};

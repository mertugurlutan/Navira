<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('integration_api_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->index();
            $table->string('label', 100);
            $table->string('token_hash', 64)->unique();
            $table->unsignedBigInteger('created_by_user_id');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_api_tokens');
    }
};

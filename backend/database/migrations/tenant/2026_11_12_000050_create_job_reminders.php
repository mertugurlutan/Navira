<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('job_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reminder_type', 60);
            $table->boolean('delivered')->default(false);
            $table->timestamp('attempted_at');
            $table->timestamps();
            $table->unique(['job_id', 'reminder_type']);
            $table->index(['reminder_type', 'attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_reminders');
    }
};

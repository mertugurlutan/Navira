<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->string('customer_notice_channel', 12)->nullable()->after('customer_phone');
            $table->timestamp('customer_notice_consent_at')->nullable()->after('customer_notice_channel');
            $table->string('uetds_status', 20)->default('not_reported');
            $table->string('uetds_reference', 100)->nullable();
            $table->timestamp('uetds_reported_at')->nullable();
            $table->text('uetds_note')->nullable();
            $table->foreignId('uetds_updated_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropColumn([
                'customer_notice_channel', 'customer_notice_consent_at',
                'uetds_status', 'uetds_reference', 'uetds_reported_at', 'uetds_note',
                'uetds_updated_by',
            ]);
        });
    }
};

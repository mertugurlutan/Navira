<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_documents', function (Blueprint $table): void {
            $table->string('document_type', 40)->default('unclassified');
            $table->text('purpose')->nullable();
            $table->string('legal_basis', 160)->nullable();
            $table->date('retention_started_on')->nullable();
            $table->date('retention_until')->nullable();
            // null = not reviewed, true = active legal hold, false = reviewed/no hold.
            $table->boolean('legal_hold')->nullable()->default(null);
            $table->text('legal_hold_reason')->nullable();
            $table->timestamp('retention_reviewed_at')->nullable();
            $table->index(['document_type', 'retention_until'], 'crm_docs_type_retention_idx');
            $table->index('legal_hold', 'crm_docs_legal_hold_idx');
        });
    }

    public function down(): void
    {
        Schema::table('crm_documents', function (Blueprint $table): void {
            $table->dropIndex('crm_docs_type_retention_idx');
            $table->dropIndex('crm_docs_legal_hold_idx');
            $table->dropColumn([
                'document_type',
                'purpose',
                'legal_basis',
                'retention_started_on',
                'retention_until',
                'legal_hold',
                'legal_hold_reason',
                'retention_reviewed_at',
            ]);
        });
    }
};

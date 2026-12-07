<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_operational_audit_evidence', function (Blueprint $table) {
            $table->unsignedBigInteger('reviewed_by')->nullable()->after('review_status');
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->string('review_notes', 2000)->nullable()->after('reviewed_at');
            $table->index(['institution_id', 'review_status'], 'tagore_audit_evidence_review_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tagore_operational_audit_evidence', function (Blueprint $table) {
            $table->dropIndex('tagore_audit_evidence_review_idx');
            $table->dropColumn(['reviewed_by', 'reviewed_at', 'review_notes']);
        });
    }
};

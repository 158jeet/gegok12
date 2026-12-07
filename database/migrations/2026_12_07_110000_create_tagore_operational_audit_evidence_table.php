<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_operational_audit_evidence', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('instance_id');
            $table->unsignedBigInteger('response_id');
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('uploaded_by');
            $table->string('disk', 40)->default('local');
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedBigInteger('duplicate_of_id')->nullable();
            $table->string('review_status', 30)->default('unverified');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['instance_id', 'response_id'], 'tagore_audit_evidence_response_idx');
            $table->index(['institution_id', 'sha256'], 'tagore_audit_evidence_hash_idx');
            $table->index(['duplicate_of_id'], 'tagore_audit_evidence_duplicate_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_operational_audit_evidence');
    }
};

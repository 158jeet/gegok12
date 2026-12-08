<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_attendance_correction_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->unsignedInteger('attendance_id');
            $table->foreign('attendance_id')->references('id')->on('attendances')->restrictOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('requested_by');
            $table->foreign('requested_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('parent_user_id')->nullable();
            $table->foreign('parent_user_id')->references('id')->on('users')->nullOnDelete();
            $table->boolean('original_status');
            $table->boolean('requested_status');
            $table->unsignedInteger('original_reason_id')->nullable();
            $table->foreign('original_reason_id', 'tag_att_corr_orig_reason_fk')->references('id')->on('absent_reasons')->nullOnDelete();
            $table->unsignedInteger('requested_reason_id')->nullable();
            $table->foreign('requested_reason_id', 'tag_att_corr_req_reason_fk')->references('id')->on('absent_reasons')->nullOnDelete();
            $table->text('original_remarks')->nullable();
            $table->text('requested_remarks')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('decided_by')->nullable();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'created_at'], 'tag_attendance_correction_queue_idx');
            $table->index(['student_id', 'created_at'], 'tag_attendance_correction_student_idx');
            $table->index(['attendance_id', 'status'], 'tag_attendance_correction_record_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_attendance_correction_requests');
    }
};

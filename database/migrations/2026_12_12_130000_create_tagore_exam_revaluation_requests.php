<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_exam_revaluation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('tagore_exams')->cascadeOnDelete();
            $table->foreignId('exam_subject_id')->constrained('tagore_exam_subjects')->cascadeOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('requested_by');
            $table->foreign('requested_by')->references('id')->on('users')->restrictOnDelete();
            $table->text('request_reason');
            $table->string('status', 16)->default('pending');
            $table->decimal('revised_marks', 8, 2)->nullable();
            $table->text('decision_note')->nullable();
            $table->unsignedInteger('decided_by')->nullable();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['exam_subject_id', 'student_id'], 'tag_exam_reval_subject_student_uq');
            $table->index(['institution_id', 'status', 'created_at'], 'tag_exam_reval_scope_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_exam_revaluation_requests');
    }
};

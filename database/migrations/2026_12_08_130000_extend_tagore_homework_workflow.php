<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('homeworks', function (Blueprint $table) {
            $table->decimal('max_marks', 8, 2)->default(100);
        });
        Schema::table('student_homework', function (Blueprint $table) {
            $table->longText('submission_text')->nullable();
            $table->decimal('marks_obtained', 8, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->unsignedInteger('attempt_number')->default(1);
            $table->boolean('late_submission')->default(false);
            $table->longText('grading_history')->nullable();
            $table->unsignedInteger('reopened_by')->nullable();
            $table->foreign('reopened_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->text('reopen_reason')->nullable();
            $table->index(['homework_id', 'user_id', 'status'], 'student_homework_workflow_idx');
        });
    }

    public function down(): void
    {
        Schema::table('student_homework', function (Blueprint $table) {
            $table->dropIndex('student_homework_workflow_idx');
            $table->dropForeign(['reopened_by']);
            $table->dropColumn(['submission_text', 'marks_obtained', 'feedback', 'graded_at', 'attempt_number', 'late_submission', 'grading_history', 'reopened_by', 'reopened_at', 'reopen_reason']);
        });
        Schema::table('homeworks', function (Blueprint $table) {
            $table->dropColumn('max_marks');
        });
    }
};

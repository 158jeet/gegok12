<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_student_lifecycle_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->restrictOnDelete();
            $table->string('action_type', 20);
            $table->date('effective_on');
            $table->unsignedInteger('source_academic_id')->nullable();
            $table->foreign('source_academic_id')->references('id')->on('student_academics')->restrictOnDelete();
            $table->unsignedInteger('target_academic_id')->nullable();
            $table->foreign('target_academic_id')->references('id')->on('student_academics')->restrictOnDelete();
            $table->unsignedBigInteger('target_institution_id')->nullable();
            $table->foreign('target_institution_id')->references('id')->on('tagore_institutions')->restrictOnDelete();
            $table->string('reason', 500);
            $table->unsignedBigInteger('previous_school_id')->nullable();
            $table->foreign('previous_school_id')->references('id')->on('schools')->nullOnDelete();
            $table->json('metadata_json')->nullable();
            $table->unsignedInteger('performed_by');
            $table->foreign('performed_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedBigInteger('reverses_action_id')->nullable()->unique('tag_student_lifecycle_reverse_once');
            $table->foreign('reverses_action_id')->references('id')->on('tagore_student_lifecycle_actions')->restrictOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'student_id', 'created_at'], 'tag_student_lifecycle_timeline_idx');
            $table->index(['action_type', 'effective_on'], 'tag_student_lifecycle_action_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_student_lifecycle_actions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_report_card_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('academic_year_id');
            $table->foreign('academic_year_id')->references('id')->on('academic_years')->cascadeOnDelete();
            $table->string('name', 160);
            $table->json('domains_json');
            $table->boolean('show_subject_marks')->default(true);
            $table->boolean('show_teacher_comments')->default(true);
            $table->string('status', 16)->default('active');
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('approved_by')->nullable();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'academic_year_id'], 'tagore_report_template_scope_year_uq');
        });

        Schema::create('tagore_student_competency_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('academic_year_id');
            $table->foreign('academic_year_id')->references('id')->on('academic_years')->cascadeOnDelete();
            $table->unsignedInteger('standard_link_id');
            $table->foreign('standard_link_id')->references('id')->on('standards_link')->cascadeOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('domain', 100);
            $table->string('competency', 190);
            $table->unsignedTinyInteger('rating');
            $table->text('teacher_comment')->nullable();
            $table->string('status', 16)->default('submitted');
            $table->unsignedInteger('assessed_by');
            $table->foreign('assessed_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('approved_by')->nullable();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'academic_year_id', 'domain', 'competency'], 'tagore_competency_student_year_uq');
            $table->index(['institution_id', 'academic_year_id', 'status'], 'tagore_competency_review_idx');
        });

        Schema::create('tagore_student_competency_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained('tagore_student_competency_assessments')->cascadeOnDelete();
            $table->unsignedInteger('actor_user_id');
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->string('event_type', 32);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16)->nullable();
            $table->json('details_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_student_competency_events');
        Schema::dropIfExists('tagore_student_competency_assessments');
        Schema::dropIfExists('tagore_report_card_templates');
    }
};

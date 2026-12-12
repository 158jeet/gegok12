<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_recruitment_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->string('full_name', 160);
            $table->string('email', 190)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('position', 160);
            $table->string('employment_type', 24)->default('full_time');
            $table->decimal('experience_years', 5, 2)->default(0);
            $table->decimal('expected_salary', 14, 2)->nullable();
            $table->unsignedSmallInteger('notice_period_days')->nullable();
            $table->string('source', 80)->nullable();
            $table->string('status', 20)->default('applied');
            $table->dateTime('interview_at')->nullable();
            $table->text('interview_feedback')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('employee_user_id')->nullable();
            $table->foreign('employee_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('updated_by')->nullable();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('hired_at')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'email'], 'tag_recruit_inst_email_uq');
            $table->index(['institution_id', 'status', 'created_at'], 'tag_recruit_scope_status_idx');
            $table->index(['institution_id', 'position'], 'tag_recruit_scope_position_idx');
        });

        Schema::create('tagore_recruitment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained('tagore_recruitment_candidates')->cascadeOnDelete();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('performed_by');
            $table->foreign('performed_by')->references('id')->on('users')->restrictOnDelete();
            $table->string('event_type', 32);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->json('details_json')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'candidate_id', 'created_at'], 'tag_recruit_event_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_recruitment_events');
        Schema::dropIfExists('tagore_recruitment_candidates');
    }
};

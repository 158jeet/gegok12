<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tagore_syllabus_units', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('school_id');
            $table->unsignedInteger('academic_year_id');
            $table->unsignedInteger('standard_link_id');
            $table->unsignedInteger('subject_id');
            $table->string('unit_code', 60)->nullable();
            $table->string('title', 190);
            $table->unsignedSmallInteger('sequence_no')->default(1);
            $table->unsignedSmallInteger('planned_sessions')->default(1);
            $table->unsignedInteger('created_by');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign('institution_id', 'tsu_institution_fk')->references('id')->on('tagore_institutions');
            $table->foreign('school_id', 'tsu_school_fk')->references('id')->on('schools');
            $table->foreign('academic_year_id', 'tsu_year_fk')->references('id')->on('academic_years');
            $table->foreign('standard_link_id', 'tsu_class_fk')->references('id')->on('standards_link');
            $table->foreign('subject_id', 'tsu_subject_fk')->references('id')->on('subjects');
            $table->foreign('created_by', 'tsu_creator_fk')->references('id')->on('users');
            $table->index(['institution_id', 'academic_year_id', 'standard_link_id', 'subject_id'], 'tsu_scope_idx');
            $table->unique(['standard_link_id', 'subject_id', 'sequence_no'], 'tsu_sequence_uniq');
        });

        Schema::create('tagore_syllabus_coverage', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unit_id')->unique();
            $table->unsignedSmallInteger('completed_sessions')->default(0);
            $table->string('status', 20)->default('planned');
            $table->text('notes')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->foreign('unit_id', 'tsc_unit_fk')->references('id')->on('tagore_syllabus_units')->cascadeOnDelete();
            $table->foreign('updated_by', 'tsc_updater_fk')->references('id')->on('users')->nullOnDelete();
            $table->foreign('approved_by', 'tsc_approver_fk')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('tagore_syllabus_coverage_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unit_id');
            $table->unsignedInteger('actor_user_id');
            $table->unsignedSmallInteger('previous_sessions')->default(0);
            $table->unsignedSmallInteger('new_sessions')->default(0);
            $table->string('event_type', 40);
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('unit_id', 'tsce_unit_fk')->references('id')->on('tagore_syllabus_units');
            $table->foreign('actor_user_id', 'tsce_actor_fk')->references('id')->on('users');
            $table->index(['unit_id', 'created_at'], 'tsce_unit_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_syllabus_coverage_events');
        Schema::dropIfExists('tagore_syllabus_coverage');
        Schema::dropIfExists('tagore_syllabus_units');
    }
};

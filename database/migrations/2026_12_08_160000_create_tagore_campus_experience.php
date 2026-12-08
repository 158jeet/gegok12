<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_parent_teacher_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions', 'id', 'tag_ptm_inst_fk')->cascadeOnDelete();
            $table->unsignedInteger('academic_year_id');
            $table->foreign('academic_year_id', 'tag_ptm_year_fk')->references('id')->on('academic_years')->restrictOnDelete();
            $table->unsignedInteger('standard_link_id');
            $table->foreign('standard_link_id', 'tag_ptm_class_fk')->references('id')->on('standards_link')->restrictOnDelete();
            $table->unsignedInteger('teacher_id');
            $table->foreign('teacher_id', 'tag_ptm_teacher_fk')->references('id')->on('users')->restrictOnDelete();
            $table->string('title', 190);
            $table->text('agenda')->nullable();
            $table->string('location', 190)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('slot_minutes')->default(10);
            $table->string('status', 20)->default('published');
            $table->unsignedInteger('created_by');
            $table->foreign('created_by', 'tag_ptm_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'standard_link_id', 'starts_at', 'status'], 'tag_ptm_scope_start_idx');
        });

        Schema::create('tagore_parent_teacher_meeting_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('tagore_parent_teacher_meetings', 'id', 'tag_ptm_slot_meeting_fk')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->string('status', 20)->default('open');
            $table->timestamps();
            $table->unique(['meeting_id', 'starts_at'], 'tag_ptm_slot_start_unique');
        });

        Schema::create('tagore_parent_teacher_meeting_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions', 'id', 'tag_ptm_booking_inst_fk')->cascadeOnDelete();
            $table->foreignId('meeting_id')->constrained('tagore_parent_teacher_meetings', 'id', 'tag_ptm_booking_meeting_fk')->cascadeOnDelete();
            $table->foreignId('slot_id')->constrained('tagore_parent_teacher_meeting_slots', 'id', 'tag_ptm_booking_slot_fk')->restrictOnDelete();
            $table->unsignedInteger('parent_user_id');
            $table->foreign('parent_user_id', 'tag_ptm_parent_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id', 'tag_ptm_student_fk')->references('id')->on('users')->restrictOnDelete();
            $table->text('parent_notes')->nullable();
            $table->string('status', 20)->default('booked');
            $table->unsignedInteger('decided_by')->nullable();
            $table->foreign('decided_by', 'tag_ptm_decider_fk')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['meeting_id', 'student_id'], 'tag_ptm_student_meeting_unique');
            $table->index(['institution_id', 'parent_user_id', 'status'], 'tag_ptm_parent_status_idx');
        });

        Schema::create('tagore_attendance_qr_tokens', function (Blueprint $table) {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('institution_id')->constrained('tagore_institutions', 'id', 'tag_att_qr_inst_fk')->cascadeOnDelete();
            $table->unsignedBigInteger('school_id');
            $table->foreign('school_id', 'tag_att_qr_school_fk')->references('id')->on('schools')->restrictOnDelete();
            $table->unsignedInteger('academic_year_id');
            $table->foreign('academic_year_id', 'tag_att_qr_year_fk')->references('id')->on('academic_years')->restrictOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id', 'tag_att_qr_student_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('standard_link_id');
            $table->foreign('standard_link_id', 'tag_att_qr_class_fk')->references('id')->on('standards_link')->restrictOnDelete();
            $table->unsignedInteger('issued_by');
            $table->foreign('issued_by', 'tag_att_qr_issuer_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->unsignedInteger('attendance_id')->nullable();
            $table->foreign('attendance_id', 'tag_att_qr_attendance_fk')->references('id')->on('attendances')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'student_id', 'expires_at'], 'tag_att_qr_student_exp_idx');
        });

        Schema::create('tagore_ai_knowledge_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions', 'id', 'tag_ai_doc_inst_fk')->cascadeOnDelete();
            $table->string('title', 190);
            $table->string('category', 80)->default('general');
            $table->string('audience', 20)->default('public');
            $table->longText('body');
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 20)->default('published');
            $table->unsignedInteger('created_by');
            $table->foreign('created_by', 'tag_ai_doc_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'audience'], 'tag_ai_doc_scope_idx');
        });

        Schema::create('tagore_ai_query_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions', 'id', 'tag_ai_query_inst_fk')->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id', 'tag_ai_query_user_fk')->references('id')->on('users')->cascadeOnDelete();
            $table->char('query_hash', 64);
            $table->unsignedSmallInteger('result_count')->default(0);
            $table->string('decision', 30)->default('allowed');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['institution_id', 'user_id', 'created_at'], 'tag_ai_query_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_ai_query_audits');
        Schema::dropIfExists('tagore_ai_knowledge_documents');
        Schema::dropIfExists('tagore_attendance_qr_tokens');
        Schema::dropIfExists('tagore_parent_teacher_meeting_bookings');
        Schema::dropIfExists('tagore_parent_teacher_meeting_slots');
        Schema::dropIfExists('tagore_parent_teacher_meetings');
    }
};

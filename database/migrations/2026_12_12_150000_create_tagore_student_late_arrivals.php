<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_student_late_arrivals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->cascadeOnDelete();
            $table->date('arrival_date');
            $table->string('session', 16);
            $table->time('expected_at');
            $table->time('arrived_at');
            $table->unsignedSmallInteger('minutes_late');
            $table->string('reason', 500)->nullable();
            $table->unsignedInteger('recorded_by');
            $table->foreign('recorded_by')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'arrival_date', 'session'], 'tag_late_student_day_session_uq');
            $table->index(['institution_id', 'arrival_date'], 'tag_late_institution_date_idx');
        });

        Schema::create('tagore_student_late_arrival_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('late_arrival_id')->constrained('tagore_student_late_arrivals')->cascadeOnDelete();
            $table->unsignedInteger('recipient_user_id');
            $table->foreign('recipient_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->unique(['late_arrival_id', 'recipient_user_id'], 'tag_late_notice_recipient_uq');
        });

        Schema::create('tagore_student_late_arrival_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('late_arrival_id')->constrained('tagore_student_late_arrivals')->cascadeOnDelete();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('performed_by');
            $table->foreign('performed_by')->references('id')->on('users')->restrictOnDelete();
            $table->string('event_type', 32);
            $table->json('details_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_student_late_arrival_events');
        Schema::dropIfExists('tagore_student_late_arrival_notices');
        Schema::dropIfExists('tagore_student_late_arrivals');
    }
};

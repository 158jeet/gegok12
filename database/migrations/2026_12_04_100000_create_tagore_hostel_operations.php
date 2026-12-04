<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_hostel_outpasses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('allocation_id')->constrained('tagore_hostel_allocations')->cascadeOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('purpose', 120);
            $table->text('reason');
            $table->dateTime('departure_at');
            $table->dateTime('expected_return_at');
            $table->string('status', 30)->default('pending');
            $table->unsignedInteger('requested_by');
            $table->foreign('requested_by')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('decided_by')->nullable();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
            $table->text('decision_notes')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'departure_at']);
            $table->index(['student_id', 'status']);
        });

        Schema::create('tagore_hostel_roll_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->string('session', 20);
            $table->string('status', 20);
            $table->unsignedInteger('marked_by');
            $table->foreign('marked_by')->references('id')->on('users')->cascadeOnDelete();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'student_id', 'attendance_date', 'session'], 'tagore_hostel_roll_call_unique');
            $table->index(['institution_id', 'attendance_date', 'session', 'status'], 'tagore_hostel_roll_call_daily');
        });

        Schema::create('tagore_hostel_mess_menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->date('menu_date');
            $table->string('meal_slot', 20);
            $table->text('menu');
            $table->string('status', 20)->default('published');
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'menu_date', 'meal_slot'], 'tagore_hostel_mess_menu_unique');
        });

        Schema::create('tagore_hostel_meal_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->cascadeOnDelete();
            $table->date('meal_date');
            $table->string('meal_slot', 20);
            $table->string('status', 20);
            $table->unsignedInteger('recorded_by');
            $table->foreign('recorded_by')->references('id')->on('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'student_id', 'meal_date', 'meal_slot'], 'tagore_hostel_meal_unique');
        });

        Schema::create('tagore_hostel_laundry_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('ticket_no', 40)->unique();
            $table->string('items_summary', 500);
            $table->unsignedSmallInteger('item_count')->default(1);
            $table->string('status', 20)->default('collected');
            $table->dateTime('collected_at');
            $table->dateTime('returned_at')->nullable();
            $table->unsignedInteger('recorded_by');
            $table->foreign('recorded_by')->references('id')->on('users')->cascadeOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'collected_at'], 'tagore_hostel_laundry_status_idx');
        });

        Schema::create('tagore_hostel_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('student_id')->nullable();
            $table->foreign('student_id')->references('id')->on('users')->nullOnDelete();
            $table->dateTime('incident_at');
            $table->string('category', 80);
            $table->string('severity', 20)->default('medium');
            $table->text('description');
            $table->text('action_taken')->nullable();
            $table->string('status', 20)->default('open');
            $table->unsignedInteger('reported_by');
            $table->foreign('reported_by')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('verified_by')->nullable();
            $table->foreign('verified_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'severity', 'status']);
        });

        Schema::create('tagore_hostel_maintenance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('tagore_hostel_rooms')->nullOnDelete();
            $table->string('category', 80);
            $table->string('priority', 20)->default('normal');
            $table->text('description');
            $table->string('status', 20)->default('open');
            $table->date('due_date')->nullable();
            $table->unsignedInteger('assigned_to')->nullable();
            $table->foreign('assigned_to')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('reported_by');
            $table->foreign('reported_by')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('completed_by')->nullable();
            $table->foreign('completed_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'priority']);
        });

        Schema::create('tagore_hostel_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('actor_user_id');
            $table->foreign('actor_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('event_type', 60);
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->json('payload_json')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['institution_id', 'occurred_at'], 'tagore_hostel_events_timeline');
            $table->index(['subject_type', 'subject_id'], 'tagore_hostel_events_subject');
            $table->index(['actor_user_id', 'occurred_at'], 'tagore_hostel_events_actor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_hostel_events');
        Schema::dropIfExists('tagore_hostel_maintenance');
        Schema::dropIfExists('tagore_hostel_incidents');
        Schema::dropIfExists('tagore_hostel_laundry_tickets');
        Schema::dropIfExists('tagore_hostel_meal_attendance');
        Schema::dropIfExists('tagore_hostel_mess_menus');
        Schema::dropIfExists('tagore_hostel_roll_calls');
        Schema::dropIfExists('tagore_hostel_outpasses');
    }
};

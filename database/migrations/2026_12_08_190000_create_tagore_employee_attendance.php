<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_employee_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedBigInteger('school_id');
            $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
            $table->unsignedInteger('employee_id');
            $table->foreign('employee_id')->references('id')->on('users')->restrictOnDelete();
            $table->date('attendance_date');
            $table->unsignedBigInteger('first_punch_id')->nullable();
            $table->unsignedBigInteger('last_punch_id')->nullable();
            $table->dateTime('check_in_at')->nullable();
            $table->dateTime('check_out_at')->nullable();
            $table->unsignedSmallInteger('work_minutes')->default(0);
            $table->string('status', 20)->default('partial');
            $table->string('source', 20)->default('biometric');
            $table->text('remarks')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'employee_id', 'attendance_date'], 'tag_employee_attendance_day_unique');
            $table->index(['institution_id', 'attendance_date', 'status', 'approved_at'], 'tag_employee_attendance_scope_idx');
        });

        Schema::table('tagore_device_biometric_punches', function (Blueprint $table) {
            $table->foreignId('attendance_id')->nullable()->constrained('tagore_employee_attendance')->nullOnDelete();
            $table->timestamp('attendance_processed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tagore_device_biometric_punches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_id');
            $table->dropColumn('attendance_processed_at');
        });
        Schema::dropIfExists('tagore_employee_attendance');
    }
};

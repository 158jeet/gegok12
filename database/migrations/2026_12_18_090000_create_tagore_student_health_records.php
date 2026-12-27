<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_student_health_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions', 'id', 'tag_st_health_inst_fk')->restrictOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id', 'tag_st_health_student_fk')->references('id')->on('users')->restrictOnDelete();
            $table->date('measured_on');
            $table->decimal('height_cm', 5, 2)->nullable();
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->decimal('bmi', 5, 2)->nullable();
            $table->string('vision_left', 40)->nullable();
            $table->string('vision_right', 40)->nullable();
            $table->string('dental_status', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('examiner_name', 150)->nullable();
            $table->unsignedInteger('recorded_by');
            $table->foreign('recorded_by', 'tag_st_health_recorder_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'student_id', 'measured_on'], 'tag_st_health_student_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_student_health_records');
    }
};

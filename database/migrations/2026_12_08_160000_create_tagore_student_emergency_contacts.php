<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_student_emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions', 'id', 'tag_st_emergency_inst_fk')->restrictOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id', 'tag_st_emergency_student_fk')->references('id')->on('users')->restrictOnDelete();
            $table->string('contact_name', 150);
            $table->string('relationship', 50);
            $table->string('phone', 30);
            $table->string('alternate_phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->unsignedTinyInteger('priority')->default(1);
            $table->boolean('can_pickup')->default(false);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('created_by');
            $table->foreign('created_by', 'tag_st_emergency_created_by_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('updated_by')->nullable();
            $table->foreign('updated_by', 'tag_st_emergency_updated_by_fk')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'student_id', 'phone'], 'tag_st_emergency_phone_unique');
            $table->index(['institution_id', 'student_id', 'status'], 'tag_st_emergency_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_student_emergency_contacts');
    }
};

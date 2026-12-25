<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('tagore_parent_visit_requests')) return;

        Schema::create('tagore_parent_visit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->unsignedInteger('parent_user_id');
            $table->foreign('parent_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->restrictOnDelete();
            $table->dateTime('requested_for');
            $table->unsignedTinyInteger('visitor_count')->default(1);
            $table->string('purpose', 30);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('decided_by')->nullable();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'requested_for'], 'tag_parent_visit_queue_idx');
            $table->index(['parent_user_id', 'status', 'requested_for'], 'tag_parent_visit_family_idx');
            $table->index(['student_id', 'requested_for'], 'tag_parent_visit_student_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_parent_visit_requests');
    }
};

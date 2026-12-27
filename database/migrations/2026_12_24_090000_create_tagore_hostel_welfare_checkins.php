<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('tagore_hostel_welfare_checkins')) return;
        Schema::create('tagore_hostel_welfare_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('recorded_by');
            $table->foreign('recorded_by')->references('id')->on('users')->restrictOnDelete();
            $table->date('checkin_date');
            $table->string('mood', 20);
            $table->unsignedTinyInteger('score');
            $table->text('notes')->nullable();
            $table->boolean('follow_up_required')->default(false);
            $table->string('follow_up_status', 20)->default('not_required');
            $table->text('follow_up_note')->nullable();
            $table->unsignedInteger('reviewed_by')->nullable();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'checkin_date', 'mood'], 'tag_hostel_wellbeing_date_idx');
            $table->index(['institution_id', 'follow_up_status', 'checkin_date'], 'tag_hostel_wellbeing_follow_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_hostel_welfare_checkins');
    }
};

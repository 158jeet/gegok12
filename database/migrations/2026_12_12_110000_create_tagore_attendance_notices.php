<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tagore_attendance_notices', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('attendance_id');
            $table->unsignedInteger('recipient_user_id');
            $table->date('notice_date');
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('attendance_id', 'tan_attendance_fk')->references('id')->on('attendances')->restrictOnDelete();
            $table->foreign('recipient_user_id', 'tan_recipient_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['attendance_id', 'recipient_user_id'], 'tan_attendance_recipient_uq');
            $table->index(['recipient_user_id', 'notice_date'], 'tan_recipient_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_attendance_notices');
    }
};

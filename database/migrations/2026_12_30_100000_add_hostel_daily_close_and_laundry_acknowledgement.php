<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_hostel_laundry_tickets', function (Blueprint $table) {
            $table->unsignedInteger('resident_acknowledged_by')->nullable();
            $table->foreign('resident_acknowledged_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('resident_acknowledged_at')->nullable();
            $table->index(['institution_id', 'status', 'resident_acknowledged_at'], 'tag_hostel_laundry_ack_idx');
        });

        Schema::create('tagore_hostel_daily_closes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->date('close_date');
            $table->unsignedInteger('active_residents');
            $table->unsignedInteger('roll_call_expected');
            $table->unsignedInteger('roll_call_recorded');
            $table->unsignedInteger('pending_outpasses');
            $table->unsignedInteger('open_incidents');
            $table->unsignedInteger('open_maintenance');
            $table->unsignedInteger('laundry_not_acknowledged');
            $table->boolean('attendance_reviewed');
            $table->boolean('outpasses_reviewed');
            $table->boolean('incidents_reviewed');
            $table->boolean('laundry_reviewed');
            $table->boolean('hygiene_checked');
            $table->text('hygiene_evidence');
            $table->text('exceptions_and_actions')->nullable();
            $table->unsignedInteger('closed_by');
            $table->foreign('closed_by')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('closed_at');
            $table->timestamps();
            $table->unique(['institution_id', 'close_date'], 'tag_hostel_daily_close_unique');
            $table->index(['institution_id', 'close_date'], 'tag_hostel_daily_close_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_hostel_daily_closes');
        Schema::table('tagore_hostel_laundry_tickets', function (Blueprint $table) {
            $table->dropIndex('tag_hostel_laundry_ack_idx');
            $table->dropForeign(['resident_acknowledged_by']);
            $table->dropColumn(['resident_acknowledged_by', 'resident_acknowledged_at']);
        });
    }
};

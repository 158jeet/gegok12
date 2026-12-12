<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_transport_trip_notices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('trip_id');
            $table->foreign('trip_id')->references('id')->on('tagore_transport_trips')->cascadeOnDelete();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->unsignedInteger('recipient_user_id');
            $table->foreign('recipient_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('event_type', 40);
            $table->timestamp('created_at');
            $table->unique(['trip_id', 'recipient_user_id', 'event_type'], 'tag_transport_trip_notice_uq');
            $table->index(['institution_id', 'created_at'], 'tag_transport_trip_notice_inst_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_transport_trip_notices');
    }
};
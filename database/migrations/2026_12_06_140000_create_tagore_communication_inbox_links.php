<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_communication_inbox_links', function (Blueprint $table) {
            $table->foreignId('delivery_id')->primary()->constrained('tagore_message_deliveries')->cascadeOnDelete();
            $table->uuid('notification_id')->unique();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'created_at'], 'tag_comm_inbox_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_communication_inbox_links');
    }
};

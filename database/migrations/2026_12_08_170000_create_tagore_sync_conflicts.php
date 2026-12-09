<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_sync_conflicts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sync_change_id')->unique();
            $table->foreign('sync_change_id', 'tag_sync_conflict_change_fk')
                ->references('id')->on('tagore_sync_changes')->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id', 'tag_sync_conflict_user_fk')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedBigInteger('device_id');
            $table->foreign('device_id', 'tag_sync_conflict_device_fk')->references('id')->on('tagore_sync_devices')->cascadeOnDelete();
            $table->string('entity', 60);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('client_payload');
            $table->json('server_snapshot');
            $table->string('status', 20)->default('pending');
            $table->string('resolution', 24)->nullable();
            $table->unsignedInteger('resolved_by')->nullable();
            $table->foreign('resolved_by', 'tag_sync_conflict_resolver_fk')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'device_id', 'status'], 'tag_sync_conflict_owner_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_sync_conflicts');
    }
};

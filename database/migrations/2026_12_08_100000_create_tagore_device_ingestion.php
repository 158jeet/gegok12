<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_device_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->string('device_code', 80)->unique();
            $table->string('device_name', 160);
            $table->string('device_type', 24);
            $table->text('secret_encrypted');
            $table->char('secret_hash', 64);
            $table->json('metadata_json')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('revoked_by')->nullable();
            $table->foreign('revoked_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id','device_type','status'], 'tag_device_scope_idx');
        });

        Schema::create('tagore_device_ingestion_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('tagore_device_integrations')->cascadeOnDelete();
            $table->string('event_key', 128);
            $table->string('event_type', 32);
            $table->char('payload_hash', 64);
            $table->json('payload_json');
            $table->string('status', 20)->default('accepted');
            $table->text('result_note')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['device_id','event_key'], 'tag_device_event_key_uq');
            $table->index(['device_id','status','created_at'], 'tag_device_event_status_idx');
        });

        Schema::create('tagore_device_biometric_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('device_id')->constrained('tagore_device_integrations')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('tagore_device_ingestion_events')->cascadeOnDelete();
            $table->string('employee_code', 80);
            $table->dateTime('punched_at');
            $table->string('direction', 12)->default('unknown');
            $table->unsignedInteger('mapped_user_id')->nullable();
            $table->foreign('mapped_user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('reconciled_by')->nullable();
            $table->foreign('reconciled_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('reconciled_at')->nullable();
            $table->string('reconciliation_note', 500)->nullable();
            $table->timestamps();
            $table->unique('event_id', 'tag_bio_event_uq');
            $table->index(['institution_id','status','punched_at'], 'tag_bio_punch_scope_idx');
        });

        Schema::create('tagore_device_vehicle_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('device_id')->constrained('tagore_device_integrations')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('tagore_device_ingestion_events')->cascadeOnDelete();
            $table->unsignedBigInteger('vehicle_id');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('speed_kph', 7, 2)->nullable();
            $table->dateTime('observed_at');
            $table->timestamps();
            $table->unique('event_id', 'tag_vehicle_event_uq');
            $table->index(['institution_id','vehicle_id','observed_at'], 'tag_vehicle_location_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_device_vehicle_locations');
        Schema::dropIfExists('tagore_device_biometric_punches');
        Schema::dropIfExists('tagore_device_ingestion_events');
        Schema::dropIfExists('tagore_device_integrations');
    }
};

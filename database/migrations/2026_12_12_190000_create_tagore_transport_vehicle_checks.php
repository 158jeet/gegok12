<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_transport_vehicle_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->unsignedBigInteger('vehicle_id');
            $table->foreign('vehicle_id')->references('id')->on('tagore_transport_vehicles')->restrictOnDelete();
            $table->string('check_type', 32);
            $table->string('reference_no', 120)->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->date('due_at')->nullable();
            $table->string('status', 24)->default('open');
            $table->text('notes');
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('resolved_by')->nullable();
            $table->foreign('resolved_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'valid_until'], 'tag_transport_check_due_idx');
            $table->index(['vehicle_id', 'check_type', 'status'], 'tag_transport_vehicle_check_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_transport_vehicle_checks');
    }
};
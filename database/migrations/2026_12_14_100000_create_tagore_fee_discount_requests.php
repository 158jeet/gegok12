<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tagore_fee_discount_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->unsignedInteger('student_id');
            $table->foreign('student_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreignId('fee_obligation_id')->constrained('tagore_fee_obligations')->restrictOnDelete();
            $table->unsignedInteger('requested_by');
            $table->foreign('requested_by')->references('id')->on('users')->restrictOnDelete();
            $table->decimal('requested_amount', 12, 2);
            $table->decimal('approved_amount', 12, 2)->nullable();
            $table->text('reason');
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('decided_by')->nullable();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'created_at'], 'tagore_fee_discount_institution_status_idx');
            $table->index(['requested_by', 'status', 'created_at'], 'tagore_fee_discount_requester_status_idx');
            $table->index(['fee_obligation_id', 'status'], 'tagore_fee_discount_obligation_status_idx');
        });

        Schema::create('tagore_fee_discount_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('tagore_fee_discount_requests')->cascadeOnDelete();
            $table->unsignedInteger('actor_id');
            $table->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();
            $table->string('event_type', 32);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->decimal('amount', 12, 2)->nullable();
            $table->text('note')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['request_id', 'created_at'], 'tagore_fee_discount_events_request_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_fee_discount_request_events');
        Schema::dropIfExists('tagore_fee_discount_requests');
    }
};

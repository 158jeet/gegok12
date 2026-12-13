<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_payment_refund_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('institution_id');
            $table->decimal('amount', 12, 2);
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('requested_by');
            $table->unsignedInteger('decided_by')->nullable();
            $table->text('decision_notes')->nullable();
            $table->string('refund_reference', 160)->nullable();
            $table->date('refund_date')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->foreign('payment_id', 'tag_refund_request_payment_fk')->references('id')->on('tagore_payments')->restrictOnDelete();
            $table->foreign('institution_id', 'tag_refund_request_institution_fk')->references('id')->on('tagore_institutions')->cascadeOnDelete();
            $table->foreign('requested_by', 'tag_refund_request_requester_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('decided_by', 'tag_refund_request_decider_fk')->references('id')->on('users')->nullOnDelete();
            $table->index(['institution_id', 'status', 'created_at'], 'tag_refund_request_queue_idx');
            $table->index(['payment_id', 'status'], 'tag_refund_request_payment_status_idx');
        });

        Schema::create('tagore_payment_refund_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('refund_request_id');
            $table->unsignedBigInteger('payment_allocation_id');
            $table->unsignedBigInteger('fee_obligation_id');
            $table->unsignedBigInteger('fee_obligation_item_id')->nullable();
            $table->unsignedBigInteger('fee_installment_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('refund_request_id', 'tag_refund_allocation_request_fk')->references('id')->on('tagore_payment_refund_requests')->cascadeOnDelete();
            $table->foreign('payment_allocation_id', 'tag_refund_allocation_payment_allocation_fk')->references('id')->on('tagore_payment_allocations')->restrictOnDelete();
            $table->foreign('fee_obligation_id', 'tag_refund_allocation_obligation_fk')->references('id')->on('tagore_fee_obligations')->restrictOnDelete();
            $table->foreign('fee_obligation_item_id', 'tag_refund_allocation_item_fk')->references('id')->on('tagore_fee_obligation_items')->nullOnDelete();
            $table->foreign('fee_installment_id', 'tag_refund_allocation_installment_fk')->references('id')->on('tagore_fee_installments')->nullOnDelete();
            $table->unique(['refund_request_id', 'payment_allocation_id'], 'tag_refund_allocation_request_line_uq');
            $table->index('payment_allocation_id', 'tag_refund_allocation_payment_line_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_payment_refund_allocations');
        Schema::dropIfExists('tagore_payment_refund_requests');
    }
};

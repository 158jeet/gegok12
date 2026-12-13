<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained('tagore_inventory_vendors')->restrictOnDelete();
            $table->string('source_module', 24);
            $table->decimal('amount', 14, 2);
            $table->date('payment_date');
            $table->string('payment_mode', 24);
            $table->string('reference', 160);
            $table->string('client_reference', 100);
            $table->foreignId('payment_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->foreignId('finance_journal_id')->nullable()->constrained('tagore_finance_journals')->restrictOnDelete();
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'client_reference'], 'tag_supplier_payment_ref_uq');
            $table->index(['institution_id', 'vendor_id', 'source_module', 'payment_date'], 'tag_supplier_payment_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_supplier_payments');
    }
};

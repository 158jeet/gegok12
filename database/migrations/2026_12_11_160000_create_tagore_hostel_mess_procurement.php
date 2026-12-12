<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('tagore_hostel_mess_purchase_orders')) {
            Schema::create('tagore_hostel_mess_purchase_orders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
                $table->foreignId('vendor_id')->constrained('tagore_inventory_vendors')->restrictOnDelete();
                $table->string('po_no', 100)->unique();
                $table->date('order_date');
                $table->decimal('total_amount', 14, 2)->default(0);
                $table->string('status', 16)->default('draft');
                $table->unsignedInteger('created_by');
                $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
                $table->unsignedInteger('approved_by')->nullable();
                $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['institution_id', 'status', 'order_date'], 'tag_mess_po_scope_idx');
            });
        }

        if (!Schema::hasTable('tagore_hostel_mess_purchase_order_lines')) {
            Schema::create('tagore_hostel_mess_purchase_order_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('purchase_order_id');
                $table->foreign('purchase_order_id', 'tag_mess_pol_po_fk')->references('id')->on('tagore_hostel_mess_purchase_orders')->cascadeOnDelete();
                $table->foreignId('stock_item_id');
                $table->foreign('stock_item_id', 'tag_mess_pol_item_fk')->references('id')->on('tagore_hostel_mess_stock_items')->restrictOnDelete();
                $table->decimal('ordered_quantity', 14, 3);
                $table->decimal('received_quantity', 14, 3)->default(0);
                $table->decimal('unit_cost', 14, 2);
                $table->decimal('line_total', 14, 2);
                $table->timestamps();
                $table->unique(['purchase_order_id', 'stock_item_id'], 'tag_mess_po_item_uq');
            });
        }

        if (!Schema::hasTable('tagore_hostel_mess_goods_receipts')) {
            Schema::create('tagore_hostel_mess_goods_receipts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
                $table->foreignId('purchase_order_id')->constrained('tagore_hostel_mess_purchase_orders')->restrictOnDelete();
                $table->string('grn_no', 120)->unique();
                $table->string('client_reference', 100);
                $table->unsignedInteger('received_by');
                $table->foreign('received_by')->references('id')->on('users')->restrictOnDelete();
                $table->timestamp('received_at');
                $table->decimal('total_amount', 14, 2)->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->unique(['institution_id', 'client_reference'], 'tag_mess_grn_ref_uq');
                $table->index(['institution_id', 'received_at'], 'tag_mess_grn_scope_idx');
            });
        }

        if (!Schema::hasTable('tagore_hostel_mess_goods_receipt_lines')) {
            Schema::create('tagore_hostel_mess_goods_receipt_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('goods_receipt_id')->constrained('tagore_hostel_mess_goods_receipts')->cascadeOnDelete();
                $table->foreignId('purchase_order_item_id');
                $table->foreign('purchase_order_item_id', 'tag_mess_grn_line_po_item_fk')->references('id')->on('tagore_hostel_mess_purchase_order_lines')->restrictOnDelete();
                $table->foreignId('stock_item_id');
                $table->foreign('stock_item_id', 'tag_mess_grn_line_item_fk')->references('id')->on('tagore_hostel_mess_stock_items')->restrictOnDelete();
                $table->decimal('received_quantity', 14, 3);
                $table->decimal('unit_cost', 14, 2);
                $table->decimal('line_total', 14, 2);
                $table->timestamps();
                $table->unique(['goods_receipt_id', 'purchase_order_item_id'], 'tag_mess_grn_line_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_hostel_mess_goods_receipt_lines');
        Schema::dropIfExists('tagore_hostel_mess_goods_receipts');
        Schema::dropIfExists('tagore_hostel_mess_purchase_order_lines');
        Schema::dropIfExists('tagore_hostel_mess_purchase_orders');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_inventory_purchase_orders', function (Blueprint $table) {
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by', 'tag_inv_po_created_by_fk')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('tagore_inventory_goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions', 'id', 'tag_inv_grn_inst_fk')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('tagore_inventory_purchase_orders', 'id', 'tag_inv_grn_po_fk')->restrictOnDelete();
            $table->string('grn_no', 100)->unique();
            $table->string('client_reference', 100);
            $table->unsignedInteger('received_by');
            $table->foreign('received_by', 'tag_inv_grn_received_by_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('received_at');
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'client_reference'], 'tag_inv_grn_client_ref_unique');
            $table->index(['institution_id', 'received_at'], 'tag_inv_grn_scope_date_idx');
        });

        Schema::create('tagore_inventory_goods_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained('tagore_inventory_goods_receipts', 'id', 'tag_inv_grn_line_receipt_fk')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('tagore_inventory_purchase_order_items', 'id', 'tag_inv_grn_line_po_item_fk')->restrictOnDelete();
            $table->foreignId('inventory_item_id')->constrained('tagore_inventory_items', 'id', 'tag_inv_grn_line_item_fk')->restrictOnDelete();
            $table->decimal('received_quantity', 14, 3);
            $table->decimal('unit_cost', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
            $table->index(['inventory_item_id', 'created_at'], 'tag_inv_grn_line_item_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_inventory_goods_receipt_lines');
        Schema::dropIfExists('tagore_inventory_goods_receipts');
        Schema::table('tagore_inventory_purchase_orders', function (Blueprint $table) {
            $table->dropForeign('tag_inv_po_created_by_fk');
            $table->dropColumn('created_by');
        });
    }
};

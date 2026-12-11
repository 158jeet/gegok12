<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('tagore_inventory_stocktakes')) {
            Schema::create('tagore_inventory_stocktakes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
                $table->string('reference', 100);
                $table->date('counted_on');
                $table->string('status', 16)->default('draft');
                $table->string('notes', 2000)->nullable();
                $table->unsignedInteger('created_by');
                $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
                $table->unsignedInteger('posted_by')->nullable();
                $table->foreign('posted_by')->references('id')->on('users')->nullOnDelete();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();
                $table->unique(['institution_id', 'reference'], 'tag_inv_stocktake_ref_uq');
                $table->index(['institution_id', 'status', 'counted_on'], 'tag_inv_stocktake_scope_idx');
            });
        }

        if (!Schema::hasTable('tagore_inventory_stocktake_lines')) {
            Schema::create('tagore_inventory_stocktake_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stocktake_id')->constrained('tagore_inventory_stocktakes')->cascadeOnDelete();
                $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
                $table->foreignId('inventory_item_id')->constrained('tagore_inventory_items')->restrictOnDelete();
                $table->decimal('expected_quantity', 14, 3);
                $table->decimal('counted_quantity', 14, 3);
                $table->decimal('variance_quantity', 14, 3);
                $table->decimal('unit_cost', 14, 2);
                $table->decimal('variance_value', 14, 2);
                $table->string('reason', 500)->nullable();
                $table->timestamps();
                $table->unique(['stocktake_id', 'inventory_item_id'], 'tag_inv_stocktake_item_uq');
                $table->index(['institution_id', 'inventory_item_id'], 'tag_inv_stocktake_line_scope_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_inventory_stocktake_lines');
        Schema::dropIfExists('tagore_inventory_stocktakes');
    }
};

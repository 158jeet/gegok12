<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tagore_inventory_stocktakes', function (Blueprint $table) {
            $table->foreignId('finance_journal_id')->nullable()->constrained('tagore_finance_journals')->nullOnDelete();
        });

        Schema::create('tagore_inventory_finance_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->unique()->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('inventory_asset_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->foreignId('inventory_adjustment_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->unsignedInteger('created_by');
            $table->unsignedInteger('updated_by');
            $table->timestamps();
            $table->foreign('created_by', 'tifm_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'tifm_updater_fk')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('tagore_inventory_finance_mapping_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mapping_id')->constrained('tagore_inventory_finance_mappings')->cascadeOnDelete();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('old_inventory_asset_account_id')->nullable()->constrained('tagore_finance_accounts')->nullOnDelete();
            $table->foreignId('new_inventory_asset_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->foreignId('old_inventory_adjustment_account_id')->nullable()->constrained('tagore_finance_accounts')->nullOnDelete();
            $table->foreignId('new_inventory_adjustment_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->unsignedInteger('changed_by');
            $table->foreign('changed_by', 'tifme_changed_by_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_inventory_finance_mapping_events');
        Schema::dropIfExists('tagore_inventory_finance_mappings');
        Schema::table('tagore_inventory_stocktakes', function (Blueprint $table) {
            $table->dropForeign(['finance_journal_id']);
            $table->dropColumn('finance_journal_id');
        });
    }
};

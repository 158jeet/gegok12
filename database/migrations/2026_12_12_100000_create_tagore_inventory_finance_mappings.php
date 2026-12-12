<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tagore_inventory_stocktakes', function (Blueprint $table) {
            $table->unsignedBigInteger('finance_journal_id')->nullable();
            $table->foreign('finance_journal_id', 'tis_finance_journal_fk')
                ->references('id')->on('tagore_finance_journals')->nullOnDelete();
        });

        Schema::create('tagore_inventory_finance_mappings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('inventory_asset_account_id');
            $table->unsignedBigInteger('inventory_adjustment_account_id');
            $table->unsignedInteger('created_by');
            $table->unsignedInteger('updated_by');
            $table->timestamps();
            $table->unique('institution_id', 'tifm_institution_uq');
            $table->foreign('institution_id', 'tifm_institution_fk')->references('id')->on('tagore_institutions')->cascadeOnDelete();
            $table->foreign('inventory_asset_account_id', 'tifm_asset_account_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('inventory_adjustment_account_id', 'tifm_adjustment_account_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('created_by', 'tifm_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'tifm_updater_fk')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('tagore_inventory_finance_mapping_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mapping_id');
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('old_inventory_asset_account_id')->nullable();
            $table->unsignedBigInteger('new_inventory_asset_account_id');
            $table->unsignedBigInteger('old_inventory_adjustment_account_id')->nullable();
            $table->unsignedBigInteger('new_inventory_adjustment_account_id');
            $table->unsignedInteger('changed_by');
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('mapping_id', 'tifme_mapping_fk')->references('id')->on('tagore_inventory_finance_mappings')->cascadeOnDelete();
            $table->foreign('institution_id', 'tifme_institution_fk')->references('id')->on('tagore_institutions')->cascadeOnDelete();
            $table->foreign('old_inventory_asset_account_id', 'tifme_old_asset_fk')->references('id')->on('tagore_finance_accounts')->nullOnDelete();
            $table->foreign('new_inventory_asset_account_id', 'tifme_new_asset_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('old_inventory_adjustment_account_id', 'tifme_old_adjustment_fk')->references('id')->on('tagore_finance_accounts')->nullOnDelete();
            $table->foreign('new_inventory_adjustment_account_id', 'tifme_new_adjustment_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('changed_by', 'tifme_changed_by_fk')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_inventory_finance_mapping_events');
        Schema::dropIfExists('tagore_inventory_finance_mappings');
        Schema::table('tagore_inventory_stocktakes', function (Blueprint $table) {
            $table->dropForeign('tis_finance_journal_fk');
            $table->dropColumn('finance_journal_id');
        });
    }
};

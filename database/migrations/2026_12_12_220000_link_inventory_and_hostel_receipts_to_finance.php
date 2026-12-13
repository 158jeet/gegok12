<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_inventory_finance_mappings', function (Blueprint $table) {
            $table->unsignedBigInteger('inventory_payable_account_id')->nullable();
            $table->foreign('inventory_payable_account_id', 'tifm_payable_account_fk')
                ->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
        });
        Schema::table('tagore_inventory_finance_mapping_events', function (Blueprint $table) {
            $table->unsignedBigInteger('old_inventory_payable_account_id')->nullable();
            $table->unsignedBigInteger('new_inventory_payable_account_id')->nullable();
            $table->foreign('old_inventory_payable_account_id', 'tifme_old_payable_fk')
                ->references('id')->on('tagore_finance_accounts')->nullOnDelete();
            $table->foreign('new_inventory_payable_account_id', 'tifme_new_payable_fk')
                ->references('id')->on('tagore_finance_accounts')->nullOnDelete();
        });
        Schema::table('tagore_inventory_goods_receipts', function (Blueprint $table) {
            $table->unsignedBigInteger('finance_journal_id')->nullable();
            $table->foreign('finance_journal_id', 'tag_inv_grn_journal_fk')
                ->references('id')->on('tagore_finance_journals')->nullOnDelete();
        });
        Schema::table('tagore_hostel_mess_goods_receipts', function (Blueprint $table) {
            $table->unsignedBigInteger('finance_journal_id')->nullable();
            $table->foreign('finance_journal_id', 'tag_mess_grn_journal_fk')
                ->references('id')->on('tagore_finance_journals')->nullOnDelete();
        });
        Schema::table('tagore_inventory_movements', function (Blueprint $table) {
            $table->string('value_direction', 10)->nullable();
            $table->unsignedBigInteger('finance_journal_id')->nullable();
            $table->foreign('finance_journal_id', 'tag_inv_move_journal_fk')
                ->references('id')->on('tagore_finance_journals')->nullOnDelete();
        });
        Schema::table('tagore_hostel_mess_stock_movements', function (Blueprint $table) {
            $table->string('value_direction', 10)->nullable();
            $table->unsignedBigInteger('finance_journal_id')->nullable();
            $table->foreign('finance_journal_id', 'tag_mess_move_journal_fk')
                ->references('id')->on('tagore_finance_journals')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tagore_hostel_mess_stock_movements', function (Blueprint $table) {
            $table->dropForeign('tag_mess_move_journal_fk');
            $table->dropColumn(['finance_journal_id', 'value_direction']);
        });
        Schema::table('tagore_inventory_movements', function (Blueprint $table) {
            $table->dropForeign('tag_inv_move_journal_fk');
            $table->dropColumn(['finance_journal_id', 'value_direction']);
        });
        Schema::table('tagore_hostel_mess_goods_receipts', function (Blueprint $table) {
            $table->dropForeign('tag_mess_grn_journal_fk');
            $table->dropColumn('finance_journal_id');
        });
        Schema::table('tagore_inventory_goods_receipts', function (Blueprint $table) {
            $table->dropForeign('tag_inv_grn_journal_fk');
            $table->dropColumn('finance_journal_id');
        });
        Schema::table('tagore_inventory_finance_mapping_events', function (Blueprint $table) {
            $table->dropForeign('tifme_old_payable_fk');
            $table->dropForeign('tifme_new_payable_fk');
            $table->dropColumn(['old_inventory_payable_account_id', 'new_inventory_payable_account_id']);
        });
        Schema::table('tagore_inventory_finance_mappings', function (Blueprint $table) {
            $table->dropForeign('tifm_payable_account_fk');
            $table->dropColumn('inventory_payable_account_id');
        });
    }
};

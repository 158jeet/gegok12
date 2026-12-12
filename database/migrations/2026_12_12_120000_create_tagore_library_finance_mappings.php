<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tagore_library_fine_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('finance_journal_id')->nullable();
            $table->foreign('finance_journal_id', 'tlfp_finance_journal_fk')
                ->references('id')->on('tagore_finance_journals')->nullOnDelete();
        });

        Schema::create('tagore_library_finance_mappings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('fine_income_account_id');
            $table->unsignedBigInteger('cash_account_id');
            $table->unsignedBigInteger('noncash_account_id');
            $table->unsignedInteger('created_by');
            $table->unsignedInteger('updated_by');
            $table->timestamps();
            $table->unique('institution_id', 'tlfm_institution_uq');
            $table->foreign('institution_id', 'tlfm_institution_fk')->references('id')->on('tagore_institutions')->cascadeOnDelete();
            $table->foreign('fine_income_account_id', 'tlfm_income_account_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('cash_account_id', 'tlfm_cash_account_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('noncash_account_id', 'tlfm_noncash_account_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('created_by', 'tlfm_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'tlfm_updater_fk')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('tagore_library_finance_mapping_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mapping_id');
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('fine_income_account_id');
            $table->unsignedBigInteger('cash_account_id');
            $table->unsignedBigInteger('noncash_account_id');
            $table->unsignedInteger('changed_by');
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('mapping_id', 'tlfme_mapping_fk')->references('id')->on('tagore_library_finance_mappings')->cascadeOnDelete();
            $table->foreign('institution_id', 'tlfme_institution_fk')->references('id')->on('tagore_institutions')->cascadeOnDelete();
            $table->foreign('fine_income_account_id', 'tlfme_income_account_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('cash_account_id', 'tlfme_cash_account_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('noncash_account_id', 'tlfme_noncash_account_fk')->references('id')->on('tagore_finance_accounts')->restrictOnDelete();
            $table->foreign('changed_by', 'tlfme_changed_by_fk')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_library_finance_mapping_events');
        Schema::dropIfExists('tagore_library_finance_mappings');
        Schema::table('tagore_library_fine_payments', function (Blueprint $table) {
            $table->dropForeign('tlfp_finance_journal_fk');
            $table->dropColumn('finance_journal_id');
        });
    }
};

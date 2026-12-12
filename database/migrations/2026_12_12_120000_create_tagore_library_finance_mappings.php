<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tagore_library_fine_payments', function (Blueprint $table) {
            $table->foreignId('finance_journal_id')->nullable()->constrained('tagore_finance_journals')->nullOnDelete();
        });

        Schema::create('tagore_library_finance_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->unique()->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('fine_income_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->foreignId('noncash_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->unsignedInteger('created_by');
            $table->unsignedInteger('updated_by');
            $table->timestamps();
            $table->foreign('created_by', 'tlfm_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'tlfm_updater_fk')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('tagore_library_finance_mapping_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mapping_id')->constrained('tagore_library_finance_mappings')->cascadeOnDelete();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('fine_income_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->foreignId('noncash_account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->unsignedInteger('changed_by');
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('changed_by', 'tlfme_changed_by_fk')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_library_finance_mapping_events');
        Schema::dropIfExists('tagore_library_finance_mappings');
        Schema::table('tagore_library_fine_payments', function (Blueprint $table) {
            $table->dropForeign(['finance_journal_id']);
            $table->dropColumn('finance_journal_id');
        });
    }
};

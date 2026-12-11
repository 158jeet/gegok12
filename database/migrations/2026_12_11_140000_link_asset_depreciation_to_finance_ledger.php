<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('tagore_assets')) {
            Schema::table('tagore_assets', function (Blueprint $table) {
                if (!Schema::hasColumn('tagore_assets', 'depreciation_expense_account_id')) {
                    $table->foreignId('depreciation_expense_account_id')->nullable()
                        ->constrained('tagore_finance_accounts')->restrictOnDelete();
                }
                if (!Schema::hasColumn('tagore_assets', 'accumulated_depreciation_account_id')) {
                    $table->foreignId('accumulated_depreciation_account_id')->nullable()
                        ->constrained('tagore_finance_accounts')->restrictOnDelete();
                }
            });
        }

        if (Schema::hasTable('tagore_finance_journals') && !Schema::hasColumn('tagore_finance_journals', 'source_key')) {
            Schema::table('tagore_finance_journals', function (Blueprint $table) {
                $table->string('source_key', 160)->nullable();
                $table->unique('source_key', 'tagore_finance_journals_source_key_uq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tagore_finance_journals') && Schema::hasColumn('tagore_finance_journals', 'source_key')) {
            Schema::table('tagore_finance_journals', function (Blueprint $table) {
                $table->dropUnique('tagore_finance_journals_source_key_uq');
                $table->dropColumn('source_key');
            });
        }

        if (Schema::hasTable('tagore_assets')) {
            Schema::table('tagore_assets', function (Blueprint $table) {
                if (Schema::hasColumn('tagore_assets', 'depreciation_expense_account_id')) {
                    $table->dropForeign(['depreciation_expense_account_id']);
                    $table->dropColumn('depreciation_expense_account_id');
                }
                if (Schema::hasColumn('tagore_assets', 'accumulated_depreciation_account_id')) {
                    $table->dropForeign(['accumulated_depreciation_account_id']);
                    $table->dropColumn('accumulated_depreciation_account_id');
                }
            });
        }
    }
};

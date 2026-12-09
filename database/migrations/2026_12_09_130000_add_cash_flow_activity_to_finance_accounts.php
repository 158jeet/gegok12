<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'cash_flow_activity' => fn (Blueprint $table) => $table->string('cash_flow_activity', 20)->nullable(),
            'cash_flow_activity_updated_by' => fn (Blueprint $table) => $table->unsignedBigInteger('cash_flow_activity_updated_by')->nullable(),
            'cash_flow_activity_updated_at' => fn (Blueprint $table) => $table->timestamp('cash_flow_activity_updated_at')->nullable(),
        ] as $column => $addColumn) {
            if (!Schema::hasColumn('tagore_finance_accounts', $column)) {
                Schema::table('tagore_finance_accounts', $addColumn);
            }
        }

        if (!Schema::hasTable('tagore_finance_account_classification_events')) {
            Schema::create('tagore_finance_account_classification_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('institution_id');
                $table->index('institution_id', 'tfc_event_inst_idx');
                $table->unsignedBigInteger('account_id');
                $table->index('account_id', 'tfc_event_account_idx');
                $table->string('previous_activity', 20)->nullable();
                $table->string('new_activity', 20)->nullable();
                $table->unsignedBigInteger('changed_by');
                $table->index('changed_by', 'tfc_event_actor_idx');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tagore_finance_account_classification_events')) {
            Schema::drop('tagore_finance_account_classification_events');
        }
        foreach (['cash_flow_activity_updated_at', 'cash_flow_activity_updated_by', 'cash_flow_activity'] as $column) {
            if (Schema::hasColumn('tagore_finance_accounts', $column)) {
                Schema::table('tagore_finance_accounts', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tagore_finance_accounts', function (Blueprint $table) {
            $table->string('cash_flow_activity', 20)->nullable();
            $table->unsignedBigInteger('cash_flow_activity_updated_by')->nullable();
            $table->timestamp('cash_flow_activity_updated_at')->nullable();
        });

        Schema::create('tagore_finance_account_classification_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id')->index();
            $table->unsignedBigInteger('account_id')->index();
            $table->string('previous_activity', 20)->nullable();
            $table->string('new_activity', 20)->nullable();
            $table->unsignedBigInteger('changed_by')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_finance_account_classification_events');
        Schema::table('tagore_finance_accounts', function (Blueprint $table) {
            $table->dropColumn(['cash_flow_activity', 'cash_flow_activity_updated_by', 'cash_flow_activity_updated_at']);
        });
    }
};

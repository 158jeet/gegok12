<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_cashier_shifts', function (Blueprint $table) {
            $table->json('payment_mode_totals_json')->nullable()->after('cash_variance');
            $table->json('payment_mode_actuals_json')->nullable()->after('payment_mode_totals_json');
            $table->json('payment_mode_variances_json')->nullable()->after('payment_mode_actuals_json');
        });
    }

    public function down(): void
    {
        Schema::table('tagore_cashier_shifts', function (Blueprint $table) {
            $table->dropColumn(['payment_mode_totals_json', 'payment_mode_actuals_json', 'payment_mode_variances_json']);
        });
    }
};
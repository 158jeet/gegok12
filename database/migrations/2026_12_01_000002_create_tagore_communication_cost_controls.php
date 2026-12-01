<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('tagore_message_deliveries', 'provider_reference')) {
            Schema::table('tagore_message_deliveries', fn (Blueprint $table) => $table->text('provider_reference')->nullable());
        }
        if (!Schema::hasColumn('tagore_message_deliveries', 'delivered_at')) {
            Schema::table('tagore_message_deliveries', fn (Blueprint $table) => $table->timestamp('delivered_at')->nullable());
        }
        if (!Schema::hasColumn('tagore_message_deliveries', 'units')) {
            Schema::table('tagore_message_deliveries', fn (Blueprint $table) => $table->unsignedInteger('units')->default(1));
        }

        Schema::create('tagore_communication_rate_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('tagore_institutions')->cascadeOnDelete();
            $table->string('channel', 30);
            $table->string('provider', 40);
            $table->decimal('unit_rate', 12, 4)->default(0);
            $table->char('currency', 3)->default('INR');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'channel', 'provider', 'status', 'effective_from'], 'tag_comm_rate_lookup_idx');
        });

        Schema::create('tagore_communication_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->unique()->constrained('tagore_institutions')->cascadeOnDelete();
            $table->char('currency', 3)->default('INR');
            $table->decimal('monthly_budget', 12, 2)->default(0);
            $table->decimal('low_balance_threshold', 12, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('updated_by')->nullable();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tagore_communication_cost_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->foreignId('campaign_id')->constrained('tagore_message_campaigns')->restrictOnDelete();
            $table->foreignId('delivery_id')->unique()->constrained('tagore_message_deliveries')->restrictOnDelete();
            $table->foreignId('rate_card_id')->nullable()->constrained('tagore_communication_rate_cards')->nullOnDelete();
            $table->string('channel', 30);
            $table->string('provider', 40);
            $table->unsignedInteger('units')->default(1);
            $table->decimal('unit_rate', 12, 4)->default(0);
            $table->decimal('amount', 12, 4)->default(0);
            $table->char('currency', 3)->default('INR');
            $table->text('provider_reference')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('status', 20)->default('unrated');
            $table->timestamps();
            $table->index(['institution_id', 'created_at'], 'tag_comm_cost_month_idx');
            $table->index(['institution_id', 'channel', 'status'], 'tag_comm_cost_channel_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_communication_cost_ledger');
        Schema::dropIfExists('tagore_communication_wallets');
        Schema::dropIfExists('tagore_communication_rate_cards');

        Schema::table('tagore_message_deliveries', function (Blueprint $table) {
            if (Schema::hasColumn('tagore_message_deliveries', 'units')) {
                $table->dropColumn('units');
            }
            if (Schema::hasColumn('tagore_message_deliveries', 'provider_reference')) {
                $table->dropColumn('provider_reference');
            }
            if (Schema::hasColumn('tagore_message_deliveries', 'delivered_at')) {
                $table->dropColumn('delivered_at');
            }
        });
    }
};
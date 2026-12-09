<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('tagore_communication_preferences')) {
            Schema::create('tagore_communication_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('channel', 30);
                $table->string('purpose', 30)->default('marketing');
                $table->string('status', 20)->default('opted_out');
                $table->string('source', 40)->default('self_service');
                $table->string('consent_version', 40)->default('2026-12-09');
                $table->timestamp('consented_at')->nullable();
                $table->timestamp('withdrawn_at')->nullable();
                $table->timestamps();
                $table->unique(['institution_id', 'user_id', 'channel', 'purpose'], 'tagore_comm_pref_unique');
                $table->index(['institution_id', 'channel', 'purpose', 'status'], 'tagore_comm_pref_scope_idx');
            });
        }

        if (!Schema::hasTable('tagore_communication_preference_events')) {
            Schema::create('tagore_communication_preference_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
                $table->string('channel', 30);
                $table->string('purpose', 30)->default('marketing');
                $table->string('old_status', 20)->nullable();
                $table->string('new_status', 20);
                $table->string('source', 40);
                $table->unsignedInteger('actor_id')->nullable();
                $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['institution_id', 'user_id', 'created_at'], 'tagore_comm_pref_event_idx');
            });
        }

        if (Schema::hasTable('tagore_message_campaigns')) {
            Schema::table('tagore_message_campaigns', function (Blueprint $table) {
                if (!Schema::hasColumn('tagore_message_campaigns', 'message_type')) {
                    $table->string('message_type', 20)->default('transactional');
                }
                if (!Schema::hasColumn('tagore_message_campaigns', 'suppressed_count')) {
                    $table->unsignedInteger('suppressed_count')->default(0);
                }
            });
        }

        if (Schema::hasTable('tagore_message_deliveries')) {
            Schema::table('tagore_message_deliveries', function (Blueprint $table) {
                if (!Schema::hasColumn('tagore_message_deliveries', 'attempt_count')) {
                    $table->unsignedTinyInteger('attempt_count')->default(0);
                }
                if (!Schema::hasColumn('tagore_message_deliveries', 'last_attempt_at')) {
                    $table->timestamp('last_attempt_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tagore_message_deliveries')) {
            Schema::table('tagore_message_deliveries', function (Blueprint $table) {
                if (Schema::hasColumn('tagore_message_deliveries', 'last_attempt_at')) $table->dropColumn('last_attempt_at');
                if (Schema::hasColumn('tagore_message_deliveries', 'attempt_count')) $table->dropColumn('attempt_count');
            });
        }
        if (Schema::hasTable('tagore_message_campaigns')) {
            Schema::table('tagore_message_campaigns', function (Blueprint $table) {
                if (Schema::hasColumn('tagore_message_campaigns', 'suppressed_count')) $table->dropColumn('suppressed_count');
                if (Schema::hasColumn('tagore_message_campaigns', 'message_type')) $table->dropColumn('message_type');
            });
        }
        Schema::dropIfExists('tagore_communication_preference_events');
        Schema::dropIfExists('tagore_communication_preferences');
    }
};

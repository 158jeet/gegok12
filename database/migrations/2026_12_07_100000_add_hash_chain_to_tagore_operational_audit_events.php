<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_operational_audit_events', function (Blueprint $table) {
            $table->char('previous_hash', 64)->nullable()->after('occurred_at');
            $table->char('event_hash', 64)->nullable()->after('previous_hash')->unique();
        });

        // Backfill existing history in stable instance/id order so the first
        // release with chain verification preserves, rather than discards, history.
        $previousByInstance = [];
        DB::table('tagore_operational_audit_events')->orderBy('instance_id')->orderBy('id')->chunk(500, function ($events) use (&$previousByInstance) {
            foreach ($events as $event) {
                $previous = $previousByInstance[$event->instance_id] ?? str_repeat('0', 64);
                $payload = (string) ($event->payload_json ?? 'null');
                $occurredAt = (string) $event->occurred_at;
                $hash = hash('sha256', json_encode([
                    (int) $event->instance_id,
                    $event->actor_user_id === null ? null : (int) $event->actor_user_id,
                    (string) $event->event_type,
                    $payload,
                    $occurredAt,
                    $previous,
                ], JSON_THROW_ON_ERROR));

                DB::table('tagore_operational_audit_events')->where('id', $event->id)->update([
                    'previous_hash' => $previous,
                    'event_hash' => $hash,
                ]);
                $previousByInstance[$event->instance_id] = $hash;
            }
        });

        Schema::table('tagore_operational_audit_events', function (Blueprint $table) {
            $table->index(['instance_id', 'event_hash'], 'tagore_audit_event_chain_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tagore_operational_audit_events', function (Blueprint $table) {
            $table->dropIndex('tagore_audit_event_chain_idx');
            $table->dropUnique(['event_hash']);
            $table->dropColumn(['previous_hash', 'event_hash']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_operational_audit_instances', function (Blueprint $table) {
            $table->char('event_chain_head', 64)->nullable()->after('id');
        });

        DB::table('tagore_operational_audit_instances')->orderBy('id')->chunkById(500, function ($instances): void {
            foreach ($instances as $instance) {
                $head = DB::table('tagore_operational_audit_events')
                    ->where('instance_id', $instance->id)
                    ->orderByDesc('id')
                    ->value('event_hash');
                if ($head !== null) {
                    DB::table('tagore_operational_audit_instances')
                        ->where('id', $instance->id)
                        ->update(['event_chain_head' => $head]);
                }
            }
        });

        Schema::table('tagore_operational_audit_instances', function (Blueprint $table) {
            $table->index('event_chain_head', 'tagore_audit_chain_head_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tagore_operational_audit_instances', function (Blueprint $table) {
            $table->dropIndex('tagore_audit_chain_head_idx');
            $table->dropColumn('event_chain_head');
        });
    }
};

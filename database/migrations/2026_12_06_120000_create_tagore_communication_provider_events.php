<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_communication_provider_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->string('provider_reference', 120);
            $table->string('provider_status', 40);
            $table->char('payload_hash', 64)->unique();
            $table->json('payload_json')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();
            $table->index(['provider', 'provider_reference'], 'tag_comm_provider_ref_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_communication_provider_events');
    }
};

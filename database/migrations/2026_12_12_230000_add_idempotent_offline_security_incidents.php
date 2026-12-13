<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_security_incidents', function (Blueprint $table) {
            $table->uuid('client_reference')->nullable();
            $table->char('payload_hash', 64)->nullable();
            $table->string('capture_source', 24)->default('online');
            $table->unique(['institution_id', 'client_reference'], 'tag_security_incident_client_uq');
        });
    }

    public function down(): void
    {
        Schema::table('tagore_security_incidents', function (Blueprint $table) {
            $table->dropUnique('tag_security_incident_client_uq');
            $table->dropColumn(['client_reference', 'payload_hash', 'capture_source']);
        });
    }
};

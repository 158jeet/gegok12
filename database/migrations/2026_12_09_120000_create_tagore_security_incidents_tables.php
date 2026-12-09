<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tagore_security_incidents')) {
            Schema::create('tagore_security_incidents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('institution_id')->index();
                $table->unsignedBigInteger('reported_by')->index();
                $table->string('incident_type', 50);
                $table->string('severity', 20)->default('medium');
                $table->dateTime('occurred_at');
                $table->string('location', 190);
                $table->text('description');
                $table->string('emergency_contact_name', 190)->nullable();
                $table->string('emergency_contact_phone', 30)->nullable();
                $table->string('status', 20)->default('open')->index();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->dateTime('reviewed_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tagore_security_incident_evidence')) {
            Schema::create('tagore_security_incident_evidence', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('incident_id')->index();
                $table->string('storage_path', 500);
                $table->string('original_name', 255);
                $table->string('mime_type', 120);
                $table->unsignedBigInteger('size_bytes');
                $table->char('sha256', 64)->index();
                $table->unsignedBigInteger('duplicate_of_evidence_id')->nullable();
                $table->unsignedBigInteger('uploaded_by')->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_security_incident_evidence');
        Schema::dropIfExists('tagore_security_incidents');
    }
};

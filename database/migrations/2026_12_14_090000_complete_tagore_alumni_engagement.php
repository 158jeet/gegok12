<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_alumni_profiles', function (Blueprint $table) {
            $table->string('industry', 120)->nullable()->after('designation');
            $table->string('city', 120)->nullable()->after('industry');
            $table->string('country', 120)->nullable()->after('city');
            $table->string('linkedin_url', 500)->nullable()->after('country');
            $table->string('consent_status', 20)->default('unknown')->after('linkedin_url');
            $table->string('verification_status', 20)->default('pending')->after('consent_status');
            $table->unsignedInteger('verified_by')->nullable()->after('verification_status');
            $table->timestamp('verified_at')->nullable()->after('verified_by');
            $table->index(['institution_id', 'passout_year', 'verification_status'], 'tagore_alumni_cohort_status_idx');
            $table->foreign('verified_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('tagore_alumni_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('alumni_profile_id')->constrained('tagore_alumni_profiles')->cascadeOnDelete();
            $table->string('interaction_type', 24);
            $table->string('subject', 190);
            $table->text('details')->nullable();
            $table->timestamp('follow_up_at')->nullable();
            $table->string('status', 16)->default('open');
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('completed_by')->nullable();
            $table->foreign('completed_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'follow_up_at'], 'tagore_alumni_followup_idx');
        });

        Schema::create('tagore_alumni_event_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('tagore_alumni_events')->cascadeOnDelete();
            $table->foreignId('alumni_profile_id')->constrained('tagore_alumni_profiles')->cascadeOnDelete();
            $table->string('attendance_status', 16)->default('registered');
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('registered_at');
            $table->timestamp('attended_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'alumni_profile_id'], 'tagore_alumni_event_profile_unique');
            $table->index(['institution_id', 'attendance_status'], 'tagore_alumni_event_attendance_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_alumni_event_registrations');
        Schema::dropIfExists('tagore_alumni_interactions');
        Schema::table('tagore_alumni_profiles', function (Blueprint $table) {
            $table->dropForeign(['verified_by']);
            $table->dropIndex('tagore_alumni_cohort_status_idx');
            $table->dropColumn(['industry', 'city', 'country', 'linkedin_url', 'consent_status', 'verification_status', 'verified_by', 'verified_at']);
        });
    }
};

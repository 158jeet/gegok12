<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_login_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreignId('institution_id')->nullable()->constrained('tagore_institutions')->nullOnDelete();
            $table->string('session_fingerprint', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('login_at')->useCurrent();
            $table->timestamp('logout_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'login_at'], 'tag_login_institution_date_idx');
            $table->index(['user_id', 'login_at'], 'tag_login_user_date_idx');
            $table->index('session_fingerprint', 'tag_login_session_fingerprint_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_login_events');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_login_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreignId('institution_id')->nullable()->constrained('tagore_institutions')->nullOnDelete();
            $table->char('identifier_hash', 64)->nullable();
            $table->string('event_type', 20)->default('failed');
            $table->string('guard', 32)->default('web');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('attempted_at');
            $table->timestamps();
            $table->index(['institution_id', 'attempted_at'], 'tag_login_attempt_scope_idx');
            $table->index(['user_id', 'attempted_at'], 'tag_login_attempt_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_login_attempts');
    }
};

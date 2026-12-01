<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('tagore_institutions')->nullOnDelete();
            $table->unsignedInteger('requester_id');
            $table->foreign('requester_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('assignee_id')->nullable();
            $table->foreign('assignee_id')->references('id')->on('users')->nullOnDelete();
            $table->string('ticket_number', 30)->nullable()->unique();
            $table->string('subject', 190);
            $table->string('category', 40)->default('general');
            $table->string('priority', 20)->default('normal');
            $table->string('status', 20)->default('open');
            $table->text('description');
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'priority'], 'tag_support_scope_status_idx');
            $table->index(['requester_id', 'status'], 'tag_support_requester_idx');
            $table->index(['assignee_id', 'status'], 'tag_support_assignee_idx');
        });

        Schema::create('tagore_support_ticket_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tagore_support_tickets')->cascadeOnDelete();
            $table->unsignedInteger('author_id')->nullable();
            $table->foreign('author_id')->references('id')->on('users')->nullOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();
            $table->index(['ticket_id', 'created_at'], 'tag_support_reply_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_support_ticket_replies');
        Schema::dropIfExists('tagore_support_tickets');
    }
};

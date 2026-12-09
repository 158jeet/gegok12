<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_finance_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->string('fiscal_year', 9);
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('budget_amount', 14, 2);
            $table->string('status', 16)->default('draft');
            $table->string('notes', 500)->nullable();
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('approved_by')->nullable();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('approval_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['institution_id','account_id','period_start','period_end'], 'tag_fin_budget_period_uq');
            $table->index(['institution_id','fiscal_year','status'], 'tag_fin_budget_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_finance_budgets');
    }
};

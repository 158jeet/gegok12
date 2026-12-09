<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_payroll_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->date('effective_from');
            $table->decimal('pf_rate', 5, 2)->default(12);
            $table->decimal('pf_wage_cap', 14, 2)->default(15000);
            $table->decimal('esi_rate', 5, 2)->default(0);
            $table->decimal('esi_wage_limit', 14, 2)->default(21000);
            $table->boolean('attendance_proration_default')->default(false);
            $table->string('status', 20)->default('draft');
            $table->string('notes', 500)->nullable();
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('approved_by')->nullable();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'effective_from'], 'tag_payroll_policy_effective_unique');
            $table->index(['institution_id', 'status', 'effective_from'], 'tag_payroll_policy_lookup_idx');
        });

        Schema::table('tagore_payroll_items', function (Blueprint $table) {
            $table->decimal('contract_basic_salary', 14, 2)->default(0);
            $table->decimal('attendance_days', 8, 2)->default(0);
            $table->unsignedSmallInteger('working_days')->default(0);
            $table->decimal('attendance_ratio', 6, 4)->default(1);
            $table->json('attendance_snapshot_json')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tagore_payroll_items', function (Blueprint $table) {
            $table->dropColumn(['contract_basic_salary', 'attendance_days', 'working_days', 'attendance_ratio', 'attendance_snapshot_json']);
        });
        Schema::dropIfExists('tagore_payroll_policies');
    }
};

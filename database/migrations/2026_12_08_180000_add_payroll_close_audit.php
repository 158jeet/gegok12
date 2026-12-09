<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_payroll_runs', function (Blueprint $table) {
            $table->unsignedInteger('closed_by')->nullable();
            $table->foreign('closed_by', 'tag_payroll_closed_by_fk')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->index(['institution_id', 'status', 'closed_at'], 'tag_payroll_close_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tagore_payroll_runs', function (Blueprint $table) {
            $table->dropIndex('tag_payroll_close_idx');
            $table->dropForeign('tag_payroll_closed_by_fk');
            $table->dropColumn(['closed_by', 'closed_at']);
        });
    }
};

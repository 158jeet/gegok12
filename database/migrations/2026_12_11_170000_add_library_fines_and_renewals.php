<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('books_lending', function (Blueprint $table) {
            $table->unsignedTinyInteger('renewal_count')->default(0)->after('due_date');
        });
        Schema::create('tagore_library_fine_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->unique()->constrained('tagore_institutions')->cascadeOnDelete();
            $table->decimal('daily_rate', 8, 2)->default(5);
            $table->unsignedTinyInteger('grace_days')->default(0);
            $table->decimal('max_fine', 10, 2)->default(500);
            $table->unsignedTinyInteger('max_renewals')->default(2);
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('tagore_library_fines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->unsignedInteger('lending_id')->unique();
            $table->foreign('lending_id')->references('id')->on('books_lending')->restrictOnDelete();
            $table->unsignedInteger('borrower_id')->nullable();
            $table->foreign('borrower_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('overdue_days');
            $table->decimal('daily_rate', 8, 2);
            $table->decimal('assessed_amount', 10, 2);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->decimal('waived_amount', 10, 2)->default(0);
            $table->string('status', 24)->default('open');
            $table->unsignedBigInteger('assessed_by')->nullable();
            $table->timestamp('assessed_at');
            $table->string('waiver_reason', 500)->nullable();
            $table->unsignedBigInteger('waiver_requested_by')->nullable();
            $table->unsignedBigInteger('waiver_approved_by')->nullable();
            $table->timestamp('waiver_approved_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'assessed_at'], 'tag_library_fines_scope_idx');
        });
        Schema::create('tagore_library_fine_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fine_id')->constrained('tagore_library_fines')->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('payment_method', 20);
            $table->string('reference', 100)->nullable();
            $table->unsignedBigInteger('received_by');
            $table->timestamp('received_at');
            $table->timestamps();
            $table->index(['fine_id', 'received_at'], 'tag_library_fine_payments_idx');
        });
        DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->orderBy('id')->chunk(200, function ($institutions) {
            foreach ($institutions as $institution) {
                DB::table('tagore_library_fine_policies')->insertOrIgnore([
                    'institution_id' => $institution->id, 'daily_rate' => 5, 'grace_days' => 0,
                    'max_fine' => 500, 'max_renewals' => 2, 'active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_library_fine_payments');
        Schema::dropIfExists('tagore_library_fines');
        Schema::dropIfExists('tagore_library_fine_policies');
        Schema::table('books_lending', function (Blueprint $table) {
            $table->dropColumn('renewal_count');
        });
    }
};

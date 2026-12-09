<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_finance_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 160);
            $table->string('account_type', 24);
            $table->string('normal_balance', 8);
            $table->foreignId('parent_id')->nullable()->constrained('tagore_finance_accounts')->nullOnDelete();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['institution_id', 'code']);
            $table->index(['institution_id', 'account_type', 'status']);
        });

        Schema::create('tagore_finance_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 16)->default('open');
            $table->unsignedInteger('closed_by')->nullable();
            $table->foreign('closed_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'starts_on', 'ends_on'], 'tag_fin_period_scope_idx');
        });

        Schema::create('tagore_finance_journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->string('voucher_no', 64);
            $table->string('voucher_type', 24);
            $table->date('entry_date');
            $table->string('narration', 500);
            $table->string('status', 16)->default('draft');
            $table->foreignId('reversal_of')->nullable()->constrained('tagore_finance_journals')->nullOnDelete();
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('posted_by')->nullable();
            $table->foreign('posted_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'voucher_no']);
            $table->index(['institution_id', 'entry_date', 'status']);
        });

        Schema::create('tagore_finance_journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained('tagore_finance_journals')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->string('line_memo', 255)->nullable();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->timestamps();
            $table->index(['account_id', 'journal_id']);
        });

        Schema::create('tagore_finance_bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('tagore_finance_accounts')->restrictOnDelete();
            $table->string('bank_reference', 160)->nullable();
            $table->date('transaction_date');
            $table->decimal('amount', 14, 2);
            $table->string('direction', 8);
            $table->string('description', 500)->nullable();
            $table->string('status', 16)->default('unmatched');
            $table->foreignId('matched_journal_id')->nullable()->constrained('tagore_finance_journals')->nullOnDelete();
            $table->foreignId('matched_line_id')->nullable()->constrained('tagore_finance_journal_lines')->nullOnDelete();
            $table->unsignedInteger('imported_by');
            $table->foreign('imported_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('matched_by')->nullable();
            $table->foreign('matched_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id','account_id','transaction_date','status'], 'tag_bank_lines_recon_idx');
            $table->unique('matched_line_id');
        });

        Schema::table('tagore_assets', function (Blueprint $table) {
            $table->string('serial_no', 120)->nullable();
            $table->unsignedInteger('useful_life_months')->nullable();
            $table->decimal('salvage_value', 14, 2)->default(0);
            $table->string('depreciation_method', 20)->default('straight_line');
            $table->decimal('accumulated_depreciation', 14, 2)->default(0);
            $table->date('last_depreciated_on')->nullable();
            $table->timestamp('disposed_at')->nullable();
            $table->index(['institution_id', 'status', 'disposed_at'], 'tag_assets_lifecycle_idx');
        });

        Schema::create('tagore_asset_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('tagore_assets')->cascadeOnDelete();
            $table->string('event_type', 24);
            $table->unsignedInteger('from_user_id')->nullable();
            $table->unsignedInteger('to_user_id')->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('performed_by');
            $table->foreign('performed_by')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'asset_id', 'created_at']);
        });

        Schema::create('tagore_asset_maintenance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('tagore_assets')->cascadeOnDelete();
            $table->string('description', 500);
            $table->decimal('cost', 14, 2)->default(0);
            $table->date('service_date');
            $table->string('status', 20)->default('open');
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('approved_by')->nullable();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status', 'service_date'], 'tag_asset_maint_scope_idx');
        });

        Schema::create('tagore_asset_disposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('tagore_assets')->cascadeOnDelete();
            $table->text('reason');
            $table->decimal('sale_amount', 14, 2)->default(0);
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('requested_by');
            $table->foreign('requested_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('decided_by')->nullable();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['asset_id', 'status']);
        });

        Schema::create('tagore_hostel_mess_stock_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('unit', 24)->default('kg');
            $table->decimal('quantity', 14, 3)->default(0);
            $table->decimal('reorder_level', 14, 3)->default(0);
            $table->decimal('unit_cost', 14, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });

        Schema::create('tagore_hostel_mess_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained('tagore_hostel_mess_stock_items')->cascadeOnDelete();
            $table->string('movement_type', 16);
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 2)->default(0);
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('performed_by');
            $table->foreign('performed_by')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'stock_item_id', 'created_at'], 'tag_mess_move_scope_idx');
        });

        Schema::create('tagore_timetable_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedInteger('standard_link_id');
            $table->unsignedInteger('teacher_id');
            $table->unsignedInteger('subject_id')->nullable();
            $table->string('room', 80)->nullable();
            $table->unsignedTinyInteger('day_of_week');
            $table->unsignedTinyInteger('period_no');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->foreign('teacher_id')->references('id')->on('users')->restrictOnDelete();
            $table->index(['institution_id', 'academic_year_id', 'day_of_week', 'period_no'], 'tag_timetable_class_slot_idx');
            $table->index(['institution_id', 'teacher_id', 'day_of_week', 'starts_at', 'ends_at'], 'tag_timetable_teacher_slot_idx');
        });

        Schema::create('tagore_timetable_substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->foreignId('slot_id')->constrained('tagore_timetable_slots')->cascadeOnDelete();
            $table->unsignedInteger('original_teacher_id');
            $table->unsignedInteger('substitute_teacher_id');
            $table->date('substitution_date');
            $table->string('reason', 500);
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('requested_by');
            $table->unsignedInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->foreign('original_teacher_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('substitute_teacher_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['institution_id', 'substitution_date', 'status'], 'tag_timetable_sub_scope_idx');
        });

        Schema::create('tagore_library_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('book_id');
            $table->unsignedInteger('user_id');
            $table->date('reserved_until')->nullable();
            $table->string('status', 16)->default('queued');
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamps();
            $table->foreign('book_id')->references('id')->on('books')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['institution_id', 'book_id', 'status']);
            $table->index(['institution_id', 'user_id', 'status']);
        });

        Schema::create('tagore_library_fines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedInteger('lending_id');
            $table->unsignedInteger('user_id');
            $table->decimal('amount', 10, 2);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->string('status', 16)->default('unpaid');
            $table->date('assessed_on');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->foreign('lending_id')->references('id')->on('books_lending')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unique('lending_id');
            $table->index(['institution_id', 'user_id', 'status']);
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_library_fines');
        Schema::dropIfExists('tagore_library_reservations');
        Schema::dropIfExists('tagore_timetable_substitutions');
        Schema::dropIfExists('tagore_timetable_slots');
        Schema::dropIfExists('tagore_hostel_mess_stock_movements');
        Schema::dropIfExists('tagore_hostel_mess_stock_items');
        Schema::dropIfExists('tagore_asset_disposals');
        Schema::dropIfExists('tagore_asset_maintenance');
        Schema::dropIfExists('tagore_asset_events');
        Schema::dropIfExists('tagore_finance_bank_statement_lines');
        Schema::table('tagore_assets', function (Blueprint $table) {
            $table->dropIndex('tag_assets_lifecycle_idx');
            $table->dropColumn(['serial_no', 'useful_life_months', 'salvage_value', 'depreciation_method', 'accumulated_depreciation', 'last_depreciated_on', 'disposed_at']);
        });
        Schema::dropIfExists('tagore_finance_journal_lines');
        Schema::dropIfExists('tagore_finance_journals');
        Schema::dropIfExists('tagore_finance_periods');
        Schema::dropIfExists('tagore_finance_accounts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('barcode', 80)->nullable()->after('isbn_number');
            $table->unique(['school_id', 'barcode'], 'books_school_barcode_unique');
        });

        Schema::table('books_lending', function (Blueprint $table) {
            $table->unsignedInteger('book_id')->nullable()->after('book_code_no');
            $table->foreign('book_id')->references('id')->on('books')->restrictOnDelete();
            $table->date('due_date')->nullable()->after('issue_date');
            $table->index(['book_code_no', 'status', 'deleted_at'], 'books_lending_active_idx');
            $table->index(['user_id', 'status', 'deleted_at'], 'books_lending_borrower_idx');
        });

        Schema::create('tagore_library_circulation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->unsignedInteger('lending_id')->nullable();
            $table->foreign('lending_id')->references('id')->on('books_lending')->restrictOnDelete();
            $table->unsignedBigInteger('reservation_id')->nullable();
            $table->foreign('reservation_id')->references('id')->on('tagore_library_reservations')->restrictOnDelete();
            $table->unsignedInteger('book_id');
            $table->foreign('book_id')->references('id')->on('books')->restrictOnDelete();
            $table->unsignedInteger('borrower_id')->nullable();
            $table->foreign('borrower_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('actor_user_id')->nullable();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('event_type', 32);
            $table->json('metadata_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['institution_id', 'created_at'], 'tag_library_events_scope_idx');
            $table->index(['book_id', 'created_at'], 'tag_library_events_book_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_library_circulation_events');
        Schema::table('books_lending', function (Blueprint $table) {
            $table->dropIndex('books_lending_active_idx');
            $table->dropIndex('books_lending_borrower_idx');
            $table->dropForeign(['book_id']);
            $table->dropColumn(['book_id', 'due_date']);
        });
        Schema::table('books', function (Blueprint $table) {
            $table->dropUnique('books_school_barcode_unique');
            $table->dropColumn('barcode');
        });
    }
};

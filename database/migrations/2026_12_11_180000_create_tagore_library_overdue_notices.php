<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_library_overdue_notices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lending_id');
            $table->unsignedBigInteger('recipient_user_id');
            $table->date('notice_date');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['lending_id', 'recipient_user_id', 'notice_date'], 'tag_library_overdue_notice_unique');
            $table->index(['recipient_user_id', 'notice_date'], 'tag_library_overdue_recipient_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_library_overdue_notices');
    }
};

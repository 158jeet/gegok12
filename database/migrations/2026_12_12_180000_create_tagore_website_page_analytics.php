<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_website_page_daily_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->cascadeOnDelete();
            $table->unsignedBigInteger('page_id');
            $table->foreign('page_id')->references('id')->on('tagore_cms_pages')->cascadeOnDelete();
            $table->date('view_date');
            $table->unsignedBigInteger('views')->default(0);
            $table->timestamps();
            $table->unique(['page_id', 'view_date'], 'tag_web_page_daily_view_uq');
            $table->index(['institution_id', 'view_date'], 'tag_web_page_daily_inst_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_website_page_daily_analytics');
    }
};
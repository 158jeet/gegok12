<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tagore_cms_pages', function (Blueprint $table) {
            if (!Schema::hasColumn('tagore_cms_pages', 'canonical_url')) $table->string('canonical_url', 2048)->nullable();
            if (!Schema::hasColumn('tagore_cms_pages', 'og_image_url')) $table->string('og_image_url', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tagore_cms_pages', function (Blueprint $table) {
            if (Schema::hasColumn('tagore_cms_pages', 'og_image_url')) $table->dropColumn('og_image_url');
            if (Schema::hasColumn('tagore_cms_pages', 'canonical_url')) $table->dropColumn('canonical_url');
        });
    }
};

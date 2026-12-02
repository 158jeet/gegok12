<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('tagore_website_sites', 'navigation_json')) {
            Schema::table('tagore_website_sites', fn (Blueprint $table) => $table->json('navigation_json')->nullable());
        }
        if (!Schema::hasColumn('tagore_website_sites', 'footer_json')) {
            Schema::table('tagore_website_sites', fn (Blueprint $table) => $table->json('footer_json')->nullable());
        }
        if (!Schema::hasColumn('tagore_website_sites', 'sitemap_enabled')) {
            Schema::table('tagore_website_sites', fn (Blueprint $table) => $table->boolean('sitemap_enabled')->default(true));
        }
    }

    public function down(): void
    {
        foreach (['navigation_json', 'footer_json', 'sitemap_enabled'] as $column) {
            if (Schema::hasColumn('tagore_website_sites', $column)) {
                Schema::table('tagore_website_sites', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};

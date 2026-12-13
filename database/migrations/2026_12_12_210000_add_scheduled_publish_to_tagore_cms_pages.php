<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('tagore_cms_pages', 'scheduled_publish_at')) {
            Schema::table('tagore_cms_pages', function (Blueprint $table) {
                $table->timestamp('scheduled_publish_at')->nullable()->index('tagore_cms_scheduled_publish_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tagore_cms_pages', 'scheduled_publish_at')) {
            Schema::table('tagore_cms_pages', function (Blueprint $table) {
                $table->dropIndex('tagore_cms_scheduled_publish_idx');
                $table->dropColumn('scheduled_publish_at');
            });
        }
    }
};

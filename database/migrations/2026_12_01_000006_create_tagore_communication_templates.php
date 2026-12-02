<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_communication_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('tagore_institutions')->nullOnDelete();
            $table->string('name', 120);
            $table->string('channel', 30);
            $table->string('provider', 30);
            $table->string('subject', 190)->nullable();
            $table->text('body');
            $table->string('language', 12)->default('en');
            $table->string('provider_template_id', 120)->nullable();
            $table->string('dlt_entity_id', 80)->nullable();
            $table->string('dlt_template_id', 120)->nullable();
            $table->string('sender_id', 32)->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('updated_by')->nullable();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'channel', 'status'], 'tag_comm_template_scope_idx');
        });

        if (!Schema::hasColumn('tagore_message_campaigns', 'template_id')) {
            Schema::table('tagore_message_campaigns', function (Blueprint $table) {
                $table->foreignId('template_id')->nullable()->constrained('tagore_communication_templates')->nullOnDelete();
                $table->index('template_id', 'tag_msg_campaign_template_idx');
            });
        }
        if (!Schema::hasColumn('tagore_message_campaigns', 'template_fingerprint')) {
            Schema::table('tagore_message_campaigns', fn (Blueprint $table) => $table->string('template_fingerprint', 64)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tagore_message_campaigns', 'template_fingerprint')) {
            Schema::table('tagore_message_campaigns', fn (Blueprint $table) => $table->dropColumn('template_fingerprint'));
        }
        if (Schema::hasColumn('tagore_message_campaigns', 'template_id')) {
            Schema::table('tagore_message_campaigns', function (Blueprint $table) {
                $table->dropForeign(['template_id']);
                $table->dropIndex('tag_msg_campaign_template_idx');
                $table->dropColumn('template_id');
            });
        }

        Schema::dropIfExists('tagore_communication_templates');
    }
};

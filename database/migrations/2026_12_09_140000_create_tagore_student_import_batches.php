<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tagore_student_import_batches')) {
            Schema::create('tagore_student_import_batches', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('institution_id')->index();
                $table->unsignedBigInteger('school_id')->index();
                $table->unsignedBigInteger('academic_year_id')->index();
                $table->unsignedBigInteger('uploaded_by')->index();
                $table->string('original_name', 255);
                $table->string('storage_path', 500);
                $table->char('file_sha256', 64);
                $table->string('status', 20)->default('previewed')->index();
                $table->unsignedInteger('row_count')->default(0);
                $table->unsignedInteger('valid_rows')->default(0);
                $table->unsignedInteger('invalid_rows')->default(0);
                $table->unsignedInteger('available_capacity')->default(0);
                $table->longText('preview_json')->nullable();
                $table->text('error_message')->nullable();
                $table->unsignedBigInteger('applied_by')->nullable();
                $table->timestamp('applied_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tagore_student_import_batch_events')) {
            Schema::create('tagore_student_import_batch_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('batch_id')->index();
                $table->unsignedBigInteger('institution_id')->index();
                $table->unsignedBigInteger('actor_id')->index();
                $table->string('event_type', 60);
                $table->longText('metadata_json')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_student_import_batch_events');
        Schema::dropIfExists('tagore_student_import_batches');
    }
};

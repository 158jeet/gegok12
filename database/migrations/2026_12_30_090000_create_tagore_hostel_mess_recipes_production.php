<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_hostel_mess_recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('meal_slot', 30);
            $table->string('serving_unit', 40)->default('portion');
            $table->unsignedInteger('base_servings')->default(1);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'name'], 'tag_mess_recipe_name_uq');
            $table->index(['institution_id', 'active', 'meal_slot'], 'tag_mess_recipe_scope_idx');
        });
        Schema::create('tagore_hostel_mess_recipe_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained('tagore_hostel_mess_recipes')->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained('tagore_hostel_mess_stock_items')->restrictOnDelete();
            $table->decimal('quantity_per_batch', 14, 3);
            $table->timestamps();
            $table->unique(['recipe_id', 'stock_item_id'], 'tag_mess_recipe_item_uq');
        });
        Schema::create('tagore_hostel_mess_production_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->foreignId('recipe_id')->constrained('tagore_hostel_mess_recipes')->restrictOnDelete();
            $table->date('production_date');
            $table->string('meal_slot', 30);
            $table->unsignedInteger('servings');
            $table->decimal('total_cost', 14, 2)->default(0);
            $table->unsignedInteger('recorded_by');
            $table->foreign('recorded_by')->references('id')->on('users')->restrictOnDelete();
            $table->string('client_reference', 100);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'client_reference'], 'tag_mess_prod_ref_uq');
            $table->index(['institution_id', 'production_date', 'meal_slot'], 'tag_mess_prod_day_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_hostel_mess_production_runs');
        Schema::dropIfExists('tagore_hostel_mess_recipe_lines');
        Schema::dropIfExists('tagore_hostel_mess_recipes');
    }
};

<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('tagore_hostel_fee_cycles')) {
            Schema::create('tagore_hostel_fee_cycles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('allocation_id')->constrained('tagore_hostel_allocations')->cascadeOnDelete();
                $table->foreignId('fee_obligation_id')->constrained('tagore_fee_obligations')->restrictOnDelete();
                $table->date('billing_period');
                $table->decimal('amount', 12, 2);
                $table->timestamps();
                $table->unique(['allocation_id', 'billing_period'], 'tagore_hostel_fee_cycle_unique');
                $table->unique('fee_obligation_id', 'tagore_hostel_fee_obligation_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tagore_hostel_fee_cycles');
    }
};

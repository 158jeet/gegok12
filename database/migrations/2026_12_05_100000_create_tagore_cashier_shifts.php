<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tagore_cashier_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('tagore_institutions')->restrictOnDelete();
            $table->unsignedInteger('cashier_user_id');
            $table->foreign('cashier_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->decimal('opening_float', 12, 2)->default(0);
            $table->text('opening_note')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->json('denominations_json')->nullable();
            $table->decimal('cash_collected', 12, 2)->nullable();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->decimal('actual_cash', 12, 2)->nullable();
            $table->decimal('cash_variance', 12, 2)->nullable();
            $table->text('variance_note')->nullable();
            $table->string('status', 24)->default('open');
            $table->string('review_status', 24)->default('not_submitted');
            $table->unsignedInteger('reviewed_by')->nullable();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedTinyInteger('active_guard')->nullable();
            $table->timestamps();
            $table->unique(['cashier_user_id', 'active_guard'], 'tag_cashier_active_shift_uq');
            $table->index(['institution_id', 'status', 'opened_at'], 'tag_cashier_shift_inst_status_idx');
        });

        Schema::table('tagore_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('cashier_shift_id')->nullable()->after('institution_id');
            $table->foreign('cashier_shift_id')->references('id')->on('tagore_cashier_shifts')->nullOnDelete();
            $table->index('cashier_shift_id', 'tag_payment_cashier_shift_idx');
        });

        DB::transaction(function () {
            $roleId = DB::table('tagore_roles')->where('code', 'CASHIER')->value('id');
            if (!$roleId) return;
            foreach ([
                ['module'=>'cashier_shift','action'=>'open','code'=>'cashier.shift.open','description'=>'Open an institution-scoped cashier cash drawer shift'],
                ['module'=>'cashier_shift','action'=>'close','code'=>'cashier.shift.close','description'=>'Close and submit a cashier shift for finance review'],
            ] as $row) {
                $id = DB::table('tagore_permissions')->where('code', $row['code'])->value('id');
                if (!$id) $id = DB::table('tagore_permissions')->insertGetId($row + ['created_at'=>now(),'updated_at'=>now()]);
                DB::table('tagore_role_permissions')->insertOrIgnore(['role_id'=>$roleId,'permission_id'=>$id]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tagore_payments', function (Blueprint $table) {
            $table->dropForeign(['cashier_shift_id']);
            $table->dropIndex('tag_payment_cashier_shift_idx');
            $table->dropColumn('cashier_shift_id');
        });
        Schema::dropIfExists('tagore_cashier_shifts');
    }
};

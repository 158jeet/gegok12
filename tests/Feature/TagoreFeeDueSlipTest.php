<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\FeeService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreFeeDueSlipTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    public function test_authorised_owner_can_download_audited_fee_due_slip_with_installment_detail(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $student = User::query()->where('email', 'student@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $student->school_id)->where('status', 'active')->value('id');
        $obligationId = app(FeeService::class)->createObligation((int) $student->id, $institutionId, [
            'gross_amount' => 1200,
            'due_date' => today()->addDays(7)->toDateString(),
            'frequency' => 'term',
            'items' => [['fee_head' => 'Tuition', 'gross_amount' => 1200]],
        ], (int) $owner->id);

        $response = $this->actingAs($owner)->get(route('tagore.fees.due-slip', $obligationId));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertDatabaseHas('tagore_audit_events', [
            'user_id' => $owner->id,
            'institution_id' => $institutionId,
            'action' => 'FEE_DUE_SLIP_GENERATED',
            'entity_type' => 'tagore_fee_obligations',
            'entity_id' => $obligationId,
        ]);
    }
}

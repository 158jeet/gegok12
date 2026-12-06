<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\FeeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TagoreCashierFamilyCheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    public function test_owner_can_collect_multiple_linked_children_in_one_family_counter_checkout(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $student = DB::table('tagore_parent_students as ps')->join('users as u','u.id','=','ps.student_id')
            ->where('ps.parent_user_id',$parent->id)->where('ps.status','active')->where('u.status','active')->whereNull('u.deleted_at')
            ->first(['u.id','u.school_id']);
        $this->assertNotNull($student);
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id',$student->school_id)->where('status','active')->value('id');

        $studentTwo = User::factory()->create([
            'school_id'=>$student->school_id,'usergroup_id'=>6,'status'=>'active',
            'name'=>'Family Checkout Sibling','email'=>'family-checkout-'.bin2hex(random_bytes(4)).'@tagore-demo.local',
        ]);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id'=>$parent->id,'student_id'=>$studentTwo->id,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $feeService = app(FeeService::class);
        $firstObligation = $feeService->createObligation((int)$student->id,$institutionId,[
            'gross_amount'=>500,'due_date'=>today()->addDays(5)->toDateString(),'frequency'=>'term',
            'items'=>[['fee_head'=>'Tuition','gross_amount'=>500]],
        ],(int)$owner->id);
        $secondObligation = $feeService->createObligation((int)$studentTwo->id,$institutionId,[
            'gross_amount'=>700,'due_date'=>today()->addDays(5)->toDateString(),'frequency'=>'term',
            'items'=>[['fee_head'=>'Tuition','gross_amount'=>700]],
        ],(int)$owner->id);

        $this->actingAs($owner)->get(route('tagore.cashier.family',['q'=>$parent->name]))
            ->assertOk()->assertSee('One family, one checkout')->assertSee('Family Checkout Sibling');

        $this->actingAs($owner)->post(route('tagore.cashier.family.collect'),[
            'parent_user_id'=>$parent->id,'payment_mode'=>'cash',
            'allocations'=>[
                ['selected'=>'1','student_id'=>$student->id,'institution_id'=>$institutionId,'fee_obligation_id'=>$firstObligation,'amount'=>500],
                ['selected'=>'1','student_id'=>$studentTwo->id,'institution_id'=>$institutionId,'fee_obligation_id'=>$secondObligation,'amount'=>700],
            ],
        ])->assertRedirect()->assertSessionHas('success');

        $payments=DB::table('tagore_payments')->where('parent_user_id',$parent->id)->where('gateway','offline')->whereIn('student_id',[$student->id,$studentTwo->id])->get();
        $this->assertCount(2,$payments);
        $this->assertSame(1200.0,round((float)$payments->sum('amount'),2));
        $this->assertSame(0.0,(float)DB::table('tagore_fee_obligations')->whereIn('id',[$firstObligation,$secondObligation])->sum('outstanding_amount'));
        $this->assertDatabaseHas('tagore_audit_events',['user_id'=>$owner->id,'action'=>'FAMILY_COUNTER_CHECKOUT_RECORDED','entity_id'=>$parent->id]);
    }

    public function test_parent_cannot_collect_for_a_child_not_linked_to_that_parent(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $parent=User::query()->where('email','parent@tagore-demo.local')->firstOrFail();
        $otherStudent=User::query()->where('email','student@tagore-demo.local')->firstOrFail();
        $institutionId=(int)DB::table('tagore_institutions')->where('school_id',$otherStudent->school_id)->where('status','active')->value('id');
        $obligationId=app(FeeService::class)->createObligation((int)$otherStudent->id,$institutionId,[
            'gross_amount'=>300,'due_date'=>today()->addDays(5)->toDateString(),'frequency'=>'term',
            'items'=>[['fee_head'=>'Tuition','gross_amount'=>300]],
        ],(int)$owner->id);
        DB::table('tagore_parent_students')->where('parent_user_id',$parent->id)->where('student_id',$otherStudent->id)->delete();

        $this->actingAs($owner)->post(route('tagore.cashier.family.collect'),[
            'parent_user_id'=>$parent->id,'payment_mode'=>'cash',
            'allocations'=>[['selected'=>'1','student_id'=>$otherStudent->id,'institution_id'=>$institutionId,'fee_obligation_id'=>$obligationId,'amount'=>300]],
        ])->assertForbidden();
        $this->assertDatabaseMissing('tagore_payments',['student_id'=>$otherStudent->id,'gateway'=>'offline','amount'=>300]);
    }
}

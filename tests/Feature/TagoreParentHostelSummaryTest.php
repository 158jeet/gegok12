<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreParentHostelSummaryTest extends TestCase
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

    public function test_parent_sees_only_linked_child_hostel_allocation_and_daily_roll_call(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $link = DB::table('tagore_parent_students as ps')
            ->join('users as child', 'child.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $parent->id)
            ->where('ps.status', 'active')
            ->where('child.status', 'active')
            ->whereNull('child.deleted_at')
            ->first(['ps.student_id']);
        $this->assertNotNull($link, 'Seeded parent must have an active linked child.');
        $student = User::query()->where('id', $link->student_id)->whereNull('deleted_at')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $student->school_id)->where('status', 'active')->value('id');
        $roomId = DB::table('tagore_hostel_rooms')->insertGetId([
            'institution_id'=>$institutionId,'hostel_name'=>'Parent Portal QA Hostel','room_no'=>'PARENT-QA-1',
            'beds'=>2,'fee'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_hostel_allocations')->insert([
            'room_id'=>$roomId,'student_id'=>$student->id,'bed_no'=>'A','check_in'=>today()->toDateString(),
            'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_hostel_roll_calls')->insert([
            'institution_id'=>$institutionId,'student_id'=>$student->id,'attendance_date'=>today()->toDateString(),
            'session'=>'morning','status'=>'present','marked_by'=>$parent->id,'created_at'=>now(),'updated_at'=>now(),
        ]);

        $this->actingAs($parent)->get(route('tagore.parent.dashboard'))
            ->assertOk()->assertSee('Academics & learning')->assertSee('Communication & support')->assertSee('Family services')
            ->assertSee('Daily diary')->assertSee('My timetable')->assertSee('Parent-teacher meetings')->assertSee('Fee wallet')->assertSee('Transport tracking')->assertSee('Messages')
            ->assertSee('Hostel & boarding updates', false)->assertSee('Parent Portal QA Hostel')->assertSee('Morning: Present');
    }
}

<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreHostelWellbeingTest extends TestCase
{
    protected function setUp(): void { parent::setUp(); DB::beginTransaction(); }
    protected function tearDown(): void { if (DB::transactionLevel() > 0) DB::rollBack(); parent::tearDown(); }

    public function test_low_morale_checkin_automatically_creates_followup_and_can_be_resolved(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $student = User::factory()->create(['school_id'=>$institution->school_id,'usergroup_id'=>6,'name'=>'Wellbeing QA Resident','email'=>'wellbeing-'.bin2hex(random_bytes(5)).'@example.invalid']);
        $roomId = DB::table('tagore_hostel_rooms')->insertGetId(['institution_id'=>$institution->id,'hostel_name'=>'Wellbeing QA Hostel','room_no'=>'W-01','beds'=>1,'fee'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        DB::table('tagore_hostel_allocations')->insert(['room_id'=>$roomId,'student_id'=>$student->id,'bed_no'=>'1','check_in'=>today()->toDateString(),'status'=>'active','created_at'=>now(),'updated_at'=>now()]);

        $this->actingAs($owner)->post(route('tagore.hostel.welfare.store'),[
            'institution_id'=>$institution->id,'student_id'=>$student->id,'checkin_date'=>today()->toDateString(),
            'mood'=>'distressed','score'=>1,'notes'=>'Resident requested a private conversation with the warden.','follow_up_required'=>0,
        ])->assertRedirect()->assertSessionHas('success');

        $checkin=DB::table('tagore_hostel_welfare_checkins')->where('student_id',$student->id)->firstOrFail();
        $this->assertTrue((bool)$checkin->follow_up_required);
        $this->assertSame('open',$checkin->follow_up_status);

        $this->actingAs($owner)->patch(route('tagore.hostel.welfare.update',$checkin->id),[
            'follow_up_status'=>'resolved','follow_up_note'=>'Warden met with the resident and recorded the agreed support plan.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_hostel_welfare_checkins',['id'=>$checkin->id,'follow_up_status'=>'resolved','reviewed_by'=>$owner->id]);
        $this->assertDatabaseHas('tagore_hostel_events',['institution_id'=>$institution->id,'event_type'=>'RESIDENT_WELLBEING_FOLLOWUP_UPDATED','subject_id'=>$checkin->id]);
    }

    public function test_student_cannot_view_or_record_hostel_wellbeing_checkins(): void
    {
        $student=User::query()->where('email','student@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($student)->get(route('tagore.hostel.index'))->assertForbidden();
        $this->actingAs($student)->post(route('tagore.hostel.welfare.store'),[
            'institution_id'=>1,'student_id'=>$student->id,'checkin_date'=>today()->toDateString(),'mood'=>'stable','score'=>3,
        ])->assertForbidden();
    }
}

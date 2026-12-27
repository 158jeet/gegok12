<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreTimetableSubstitutionTest extends TestCase
{
    protected function setUp(): void { parent::setUp(); DB::beginTransaction(); }
    protected function tearDown(): void { if (DB::transactionLevel() > 0) DB::rollBack(); parent::tearDown(); }

    public function test_auto_suggestions_exclude_timetable_conflicts_and_approved_leave(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)->where('status','active')->whereNull('deleted_at')->firstOrFail();
        $original=User::query()->where('email','teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacherRoleId=(int)DB::table('tagore_roles')->where('code','TEACHER')->where('status','active')->value('id');
        $academicYearId=(int)DB::table('academic_years')->where('school_id',$institution->school_id)->where('status',1)->orderByDesc('id')->value('id');
        $standardLinkId=(int)DB::table('standards_link')->where('school_id',$institution->school_id)->where('status',1)->orderBy('id')->value('id');
        $this->assertGreaterThan(0,$teacherRoleId); $this->assertGreaterThan(0,$academicYearId); $this->assertGreaterThan(0,$standardLinkId);

        $createTeacher=function(string $prefix)use($institution,$teacherRoleId):User{
            $teacher=User::factory()->create(['school_id'=>$institution->school_id,'usergroup_id'=>5,'name'=>$prefix.' '.Str::upper(Str::random(4)),'email'=>Str::lower($prefix).'-'.Str::lower(Str::random(8)).'@example.invalid']);
            DB::table('tagore_user_roles')->insert(['user_id'=>$teacher->id,'role_id'=>$teacherRoleId,'institution_id'=>$institution->id,'status'=>'active','start_date'=>today()->toDateString(),'end_date'=>null,'created_at'=>now(),'updated_at'=>now()]);
            return $teacher;
        };
        $available=$createTeacher('Available substitute');
        $busy=$createTeacher('Busy substitute');
        $onLeave=$createTeacher('On leave substitute');
        $slotId=DB::table('tagore_timetable_slots')->insertGetId(['institution_id'=>$institution->id,'academic_year_id'=>$academicYearId,'standard_link_id'=>$standardLinkId,'teacher_id'=>$original->id,'subject_id'=>null,'room'=>'QA Room 1','day_of_week'=>today()->dayOfWeekIso,'period_no'=>1,'starts_at'=>'09:00:00','ends_at'=>'09:45:00','status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        DB::table('tagore_timetable_slots')->insert(['institution_id'=>$institution->id,'academic_year_id'=>$academicYearId,'standard_link_id'=>$standardLinkId,'teacher_id'=>$busy->id,'subject_id'=>null,'room'=>'QA Room 2','day_of_week'=>today()->dayOfWeekIso,'period_no'=>2,'starts_at'=>'09:15:00','ends_at'=>'10:00:00','status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        DB::table('teacher_leave_applications')->insert(['school_id'=>$institution->school_id,'academic_year_id'=>$academicYearId,'standardLink_id'=>null,'user_id'=>$onLeave->id,'from_date'=>today()->startOfDay()->toDateTimeString(),'to_date'=>today()->endOfDay()->toDateTimeString(),'reason_id'=>null,'remarks'=>'QA approved leave','leave_type_id'=>null,'approved_by'=>$owner->id,'approved_on'=>today()->toDateString(),'comments'=>null,'session'=>'day','status'=>'approved','created_at'=>now(),'updated_at'=>now(),'deleted_at'=>null]);

        $response=$this->actingAs($owner)->getJson(route('tagore.parity-workflows.timetable.substitutions.suggestions',['slot_id'=>$slotId,'substitution_date'=>today()->toDateString()]))->assertOk();
        $response->assertJsonFragment(['id'=>$available->id])->assertJsonMissing(['id'=>$busy->id])->assertJsonMissing(['id'=>$onLeave->id]);
    }

    public function test_teacher_cannot_view_substitution_suggestions(): void
    {
        $teacher=User::query()->where('email','teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($teacher)->getJson(route('tagore.parity-workflows.timetable.substitutions.suggestions',['slot_id'=>1,'substitution_date'=>today()->toDateString()]))->assertForbidden();
    }
}

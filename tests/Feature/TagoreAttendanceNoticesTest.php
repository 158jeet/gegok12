<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreAttendanceNoticesTest extends TestCase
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

    public function test_daily_absence_notices_are_sent_once_to_linked_active_parents_only(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $schoolId=(int)$owner->school_id;
        $class=DB::table('standards_link')->where('school_id',$schoolId)->where('status',1)
            ->whereNull('deleted_at')->firstOrFail();
        $student=User::factory()->create([
            'school_id'=>$schoolId,'usergroup_id'=>6,'name'=>'Absence Alert Student','status'=>'active',
        ]);
        $parent=User::factory()->create([
            'school_id'=>$schoolId,'usergroup_id'=>7,'name'=>'Linked Parent','status'=>'active',
        ]);
        $unrelatedParent=User::factory()->create([
            'school_id'=>$schoolId,'usergroup_id'=>7,'name'=>'Unrelated Parent','status'=>'active',
        ]);

        DB::table('tagore_parent_students')->insert([
            'parent_user_id'=>$parent->id,'student_id'=>$student->id,
            'relationship'=>'parent','is_primary'=>true,'is_guardian'=>true,'status'=>'active',
            'created_at'=>now(),'updated_at'=>now(),
        ]);

        $attendanceId=DB::table('attendances')->insertGetId([
            'school_id'=>$schoolId,'academic_year_id'=>$class->academic_year_id,
            'standardLink_id'=>$class->id,'user_id'=>$student->id,
            'date'=>today()->setTime(8,0),'session'=>'forenoon','status'=>false,
            'reason_id'=>null,'remarks'=>'Absent without prior notice','recorded_by'=>$owner->id,
            'created_at'=>now(),'updated_at'=>now(),
        ]);

        Artisan::call('tagore:attendance:absence-notices');
        Artisan::call('tagore:attendance:absence-notices');

        $this->assertDatabaseHas('tagore_attendance_notices',[
            'attendance_id'=>$attendanceId,'recipient_user_id'=>$parent->id,'notice_date'=>today()->toDateString(),
        ]);
        $this->assertSame(1,DB::table('tagore_attendance_notices')->where('attendance_id',$attendanceId)->count());
        $this->assertSame(1,DB::table('notifications')->where('notifiable_id',$parent->id)
            ->where('data','like','%Student absence alert%')->count());
        $this->assertSame(0,DB::table('notifications')->where('notifiable_id',$unrelatedParent->id)
            ->where('data','like','%Student absence alert%')->count());

        $notification=DB::table('notifications')->where('notifiable_id',$parent->id)
            ->where('data','like','%Student absence alert%')->first();
        $payload=json_decode($notification->data,true);
        $this->assertStringContainsString('Absence Alert Student',$payload['data']['message']);
        $this->assertStringContainsString('morning',$payload['data']['message']);
    }

    public function test_present_attendance_does_not_generate_an_absence_notice(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $schoolId=(int)$owner->school_id;
        $class=DB::table('standards_link')->where('school_id',$schoolId)->where('status',1)
            ->whereNull('deleted_at')->firstOrFail();
        $student=User::factory()->create([
            'school_id'=>$schoolId,'usergroup_id'=>6,'name'=>'Present Student','status'=>'active',
        ]);
        $parent=User::factory()->create([
            'school_id'=>$schoolId,'usergroup_id'=>7,'name'=>'Present Student Parent','status'=>'active',
        ]);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id'=>$parent->id,'student_id'=>$student->id,
            'relationship'=>'parent','is_primary'=>true,'is_guardian'=>true,'status'=>'active',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $attendanceId=DB::table('attendances')->insertGetId([
            'school_id'=>$schoolId,'academic_year_id'=>$class->academic_year_id,
            'standardLink_id'=>$class->id,'user_id'=>$student->id,
            'date'=>today()->setTime(8,0),'session'=>'forenoon','status'=>true,
            'reason_id'=>null,'remarks'=>null,'recorded_by'=>$owner->id,
            'created_at'=>now(),'updated_at'=>now(),
        ]);

        Artisan::call('tagore:attendance:absence-notices');

        $this->assertDatabaseMissing('tagore_attendance_notices',['attendance_id'=>$attendanceId]);
        $this->assertSame(0,DB::table('notifications')->where('notifiable_id',$parent->id)
            ->where('data','like','%Student absence alert%')->count());
    }
}

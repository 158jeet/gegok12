<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreDashboardAttendanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_school_dashboard_uses_real_attendance_register_data(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->first();
        $this->assertNotNull($institution);

        $academicYearId = DB::table('academic_years')->where('school_id', $institution->school_id)->value('id');
        if (!$academicYearId) {
            $academicYearId = DB::table('academic_years')->insertGetId([
                'school_id' => $institution->school_id,
                'name' => 'Dashboard attendance QA ' . bin2hex(random_bytes(3)),
                'start_date' => today()->startOfYear(),
                'end_date' => today()->endOfYear(),
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'Dashboard Attendance QA Student',
            'email' => 'dashboard-attendance-' . bin2hex(random_bytes(5)) . '@tagore-demo.local',
        ]);

        DB::table('attendances')->insert([
            'school_id' => $institution->school_id,
            'academic_year_id' => $academicYearId,
            'standardLink_id' => null,
            'user_id' => $student->id,
            'date' => now(),
            'session' => 'forenoon',
            'status' => true,
            'reason_id' => null,
            'remarks' => 'Synthetic dashboard acceptance record',
            'recorded_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]);

        $this->actingAs($owner)->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertSee('Attendance today')
            ->assertSee('Attendance trend')
            ->assertSee('attendance register');
    }
}

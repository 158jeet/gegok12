<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreLateArrivalTest extends TestCase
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

    public function test_late_arrival_routes_are_registered_and_parent_cannot_record_them(): void
    {
        $this->assertNotNull(app('router')->getRoutes()->getByName('tagore.attendance.late-arrivals.index'));
        $this->assertNotNull(app('router')->getRoutes()->getByName('tagore.attendance.late-arrivals.store'));
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $this->actingAs($parent)->get(route('tagore.attendance.late-arrivals.index'))->assertForbidden();
    }

    public function test_late_arrival_capture_calculates_minutes_and_sends_one_alert_to_each_linked_parent(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();

        $this->actingAs($owner)->get(route('tagore.attendance.late-arrivals.index'))
            ->assertOk()->assertSee('Student late arrivals');

        $this->post(route('tagore.attendance.late-arrivals.store'), [
            'institution_id' => $institution->id, 'student_id' => $student->id,
            'arrival_date' => today()->toDateString(), 'session' => 'forenoon',
            'expected_at' => '07:30', 'arrived_at' => '08:05', 'reason' => 'Transport delay',
        ])->assertRedirect()->assertSessionHas('success');

        $arrival = DB::table('tagore_student_late_arrivals')->where('student_id', $student->id)
            ->whereDate('arrival_date', today())->firstOrFail();
        $this->assertSame(35, (int) $arrival->minutes_late);
        $this->assertDatabaseHas('tagore_student_late_arrival_events', [
            'late_arrival_id' => $arrival->id, 'event_type' => 'recorded', 'performed_by' => $owner->id,
        ]);

        Artisan::call('tagore:attendance:late-arrival-notices');
        Artisan::call('tagore:attendance:late-arrival-notices');

        $this->assertSame(1, DB::table('tagore_student_late_arrival_notices')
            ->where('late_arrival_id', $arrival->id)->where('recipient_user_id', $parent->id)->count());
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $parent->id)
            ->where('data', 'like', '%Student late-arrival alert%')->count());
        $notification = DB::table('notifications')->where('notifiable_id', $parent->id)
            ->where('data', 'like', '%Student late-arrival alert%')->first();
        $payload = json_decode($notification->data, true);
        $this->assertStringContainsString('35 minutes late', $payload['data']['message']);
        $this->assertStringContainsString('Student', $payload['data']['message']);
        $this->assertSame(route('tagore.parent.dashboard'), $payload['data']['url']);
    }

    public function test_arrival_before_expected_time_is_rejected(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->post(route('tagore.attendance.late-arrivals.store'), [
            'institution_id' => $institution->id, 'student_id' => $student->id,
            'arrival_date' => today()->toDateString(), 'session' => 'forenoon',
            'expected_at' => '07:30', 'arrived_at' => '07:20',
        ])->assertSessionHasErrors('arrived_at');
        $this->assertDatabaseMissing('tagore_student_late_arrivals', [
            'student_id' => $student->id, 'arrival_date' => today()->toDateString(),
        ]);
    }
}

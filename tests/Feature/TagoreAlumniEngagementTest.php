<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreAlumniEngagementTest extends TestCase
{
    private User $owner;
    private object $institution;
    private int $studentId;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $this->institution = DB::table('tagore_institutions')
            ->where('school_id', $this->owner->school_id)->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $student = DB::table('users as u')->join('student_academics as sa', 'sa.user_id', '=', 'u.id')
            ->where('u.school_id', $this->institution->school_id)->where('u.usergroup_id', 6)
            ->where('u.status', 'active')->whereNull('u.deleted_at')->where('sa.school_id', $this->institution->school_id)
            ->first(['u.id']);
        $this->assertNotNull($student, 'Acceptance fixture needs one active student with an academic record.');
        $this->studentId = (int) $student->id;
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    private function createProfile(): int
    {
        $this->actingAs($this->owner)->post(route('tagore.platform.alumni'), [
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentId,
            'passout_year' => now()->year - 1,
            'course' => 'Senior Secondary',
            'current_org' => 'QA Organisation',
            'designation' => 'Engineer',
            'industry' => 'Technology',
            'email' => 'alumni-qa@example.invalid',
            'consent_status' => 'opted_in',
        ])->assertRedirect()->assertSessionHas('success');

        return (int) DB::table('tagore_alumni_profiles')
            ->where('institution_id', $this->institution->id)->where('student_id', $this->studentId)->value('id');
    }

    public function test_alumni_profile_is_linked_to_same_institution_student_and_logged(): void
    {
        $profileId = $this->createProfile();
        $this->assertDatabaseHas('tagore_alumni_profiles', [
            'id' => $profileId,
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentId,
            'verification_status' => 'pending',
            'consent_status' => 'unknown',
            'current_org' => 'QA Organisation',
        ]);
        $this->assertDatabaseHas('tagore_alumni_interactions', [
            'alumni_profile_id' => $profileId,
            'interaction_type' => 'profile',
            'status' => 'completed',
        ]);
        $this->actingAs($this->owner)->get(route('tagore.platform.index'))
            ->assertOk()->assertSee('Alumni directory &amp; verification')->assertSee('QA Organisation');
    }

    public function test_alumni_profile_rejects_student_from_another_institution(): void
    {
        $other = DB::table('tagore_institutions')->where('status', 'active')
            ->where('id', '!=', $this->institution->id)->first();
        $this->assertNotNull($other);
        $this->actingAs($this->owner)->post(route('tagore.platform.alumni'), [
            'institution_id' => $other->id,
            'student_id' => $this->studentId,
            'passout_year' => now()->year - 1,
        ])->assertStatus(422);
        $this->assertDatabaseMissing('tagore_alumni_profiles', [
            'institution_id' => $other->id,
            'student_id' => $this->studentId,
        ]);
    }

    public function test_verification_consent_and_follow_up_lifecycle_is_audited(): void
    {
        $profileId = $this->createProfile();
        $this->actingAs($this->owner)->patch(route('tagore.platform.alumni.verify', $profileId))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_alumni_profiles', [
            'id' => $profileId, 'verification_status' => 'verified', 'verified_by' => $this->owner->id,
        ]);

        $this->actingAs($this->owner)->patch(route('tagore.platform.alumni.consent', $profileId), [
            'consent_status' => 'opted_out',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_alumni_profiles', ['id' => $profileId, 'consent_status' => 'opted_out']);

        $this->actingAs($this->owner)->post(route('tagore.platform.alumni.interactions.store', $profileId), [
            'interaction_type' => 'mentoring',
            'subject' => 'Mentoring follow-up',
            'details' => 'Discuss alumni mentoring programme.',
            'follow_up_at' => now()->addDays(2)->toDateTimeString(),
        ])->assertRedirect()->assertSessionHas('success');
        $interaction = DB::table('tagore_alumni_interactions')->where('alumni_profile_id', $profileId)
            ->where('interaction_type', 'mentoring')->firstOrFail();
        $this->actingAs($this->owner)->patch(route('tagore.platform.alumni.interactions.complete', $interaction->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_alumni_interactions', [
            'id' => $interaction->id, 'status' => 'completed', 'completed_by' => $this->owner->id,
        ]);
        $this->actingAs($this->owner)->patch(route('tagore.platform.alumni.interactions.complete', $interaction->id))
            ->assertStatus(422);
    }

    public function test_alumni_event_registration_is_same_institution_and_idempotent(): void
    {
        $profileId = $this->createProfile();
        $eventId = DB::table('tagore_alumni_events')->insertGetId([
            'institution_id' => $this->institution->id,
            'title' => 'Alumni QA Reunion',
            'starts_at' => now()->addDays(30),
            'ends_at' => now()->addDays(30)->addHours(2),
            'description' => 'Acceptance event',
            'status' => 'planned',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs($this->owner)->post(route('tagore.platform.events.registrations.store', $eventId), [
            'alumni_profile_id' => $profileId,
        ])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->owner)->post(route('tagore.platform.events.registrations.store', $eventId), [
            'alumni_profile_id' => $profileId,
        ])->assertRedirect()->assertSessionHas('success');
        $registration = DB::table('tagore_alumni_event_registrations')
            ->where('event_id', $eventId)->where('alumni_profile_id', $profileId)->firstOrFail();
        $this->assertSame(1, DB::table('tagore_alumni_event_registrations')->where('event_id', $eventId)->count());

        $this->actingAs($this->owner)->patch(route('tagore.platform.events.registrations.attendance', $registration->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_alumni_event_registrations', [
            'id' => $registration->id, 'attendance_status' => 'attended',
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreOwnerPlatformAdministrationTest extends TestCase
{
    private User $owner;
    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $this->teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_owner_can_update_group_profile_and_audit_the_change(): void
    {
        $this->actingAs($this->owner)->patch(route('tagore.admin.group.update'), [
            'name' => 'Tagore Group QA',
            'legal_name' => 'Tagore Education Trust QA',
            'email' => 'group-qa@tagore-demo.local',
            'phone' => '+91-9999999999',
            'address' => 'Gudha Gorji, Rajasthan',
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_groups', [
            'code' => 'TAGORE',
            'name' => 'Tagore Group QA',
            'legal_name' => 'Tagore Education Trust QA',
            'email' => 'group-qa@tagore-demo.local',
        ]);
        $this->assertDatabaseHas('tagore_audit_events', [
            'action' => 'group.settings.updated',
            'entity_type' => 'TagoreGroup',
        ]);
    }

    public function test_owner_can_suspend_and_reactivate_an_institution_without_deleting_data(): void
    {
        $institutionId = $this->secondActiveInstitution();
        $this->actingAs($this->owner)->patch(route('tagore.admin.institutions.update', $institutionId), [
            'display_name' => 'Tagore Institution QA',
            'type' => 'school',
            'status' => 'inactive',
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_institutions', [
            'id' => $institutionId,
            'display_name' => 'Tagore Institution QA',
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('tagore_audit_events', [
            'action' => 'institution.settings.updated',
            'entity_type' => 'TagoreInstitution',
            'entity_id' => $institutionId,
        ]);

        $this->actingAs($this->owner)->patch(route('tagore.admin.institutions.update', $institutionId), [
            'display_name' => 'Tagore Institution QA',
            'type' => 'school',
            'status' => 'active',
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_institutions', [
            'id' => $institutionId,
            'status' => 'active',
        ]);
    }

    public function test_owner_cannot_suspend_the_last_active_institution(): void
    {
        $activeIds = DB::table('tagore_institutions')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id');
        $this->assertGreaterThan(0, $activeIds->count());

        $lastActiveId = (int) $activeIds->last();
        DB::table('tagore_institutions')
            ->whereIn('id', $activeIds->reject(fn ($id) => (int) $id === $lastActiveId)->all())
            ->update(['status' => 'inactive', 'updated_at' => now()]);

        $this->actingAs($this->owner)->patch(route('tagore.admin.institutions.update', $lastActiveId), [
            'display_name' => 'Last Active Institution',
            'type' => 'school',
            'status' => 'inactive',
        ])->assertStatus(422);

        $this->assertDatabaseHas('tagore_institutions', [
            'id' => $lastActiveId,
            'status' => 'active',
        ]);
    }

    public function test_non_owner_cannot_change_group_or_institution_settings(): void
    {
        $institutionId = (int) DB::table('tagore_institutions')->where('status', 'active')->orderBy('id')->value('id');

        $this->actingAs($this->teacher)->patch(route('tagore.admin.group.update'), [
            'name' => 'Unauthorized Group Change',
        ])->assertForbidden();

        $this->actingAs($this->teacher)->patch(route('tagore.admin.institutions.update', $institutionId), [
            'display_name' => 'Unauthorized Institution Change',
            'type' => 'school',
            'status' => 'inactive',
        ])->assertForbidden();
    }

    public function test_published_internal_social_posts_appear_in_the_dashboard_feed_but_drafts_do_not(): void
    {
        $institutionId = (int) DB::table('tagore_institutions')
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $institutionId);

        DB::table('tagore_social_posts')->insert([
            [
                'institution_id' => $institutionId,
                'author_id' => $this->teacher->id,
                'group_name' => 'Campus updates',
                'title' => 'QA published campus update',
                'body' => 'A published update should appear in the dashboard live feed.',
                'attachment_path' => null,
                'status' => 'published',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'institution_id' => $institutionId,
                'author_id' => $this->teacher->id,
                'group_name' => 'Drafts',
                'title' => 'QA unpublished draft',
                'body' => 'Draft content must remain private until publication.',
                'attachment_path' => null,
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $schoolId = (int) DB::table('tagore_institutions')->where('id', $institutionId)->value('school_id');
        $academicYearId = (int) DB::table('academic_years')->where('school_id', $schoolId)
            ->where('status', 1)->whereNull('deleted_at')->orderByDesc('id')->value('id');
        $this->assertGreaterThan(0, $academicYearId);
        DB::table('notice_board')->insert([
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'standardLink_id' => null,
            'background_id' => null,
            'type' => 'school',
            'title' => 'QA published school announcement',
            'publish_date' => now()->subMinute(),
            'expire_date' => now()->addDays(7),
            'description' => 'Important school announcement for the whole institution.',
            'attachment_file' => null,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->owner)
            ->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertSee('QA published campus update')
            ->assertSee('A published update should appear in the dashboard live feed.')
            ->assertSee('QA published school announcement')
            ->assertSee('Important school announcement for the whole institution.')
            ->assertDontSee('QA unpublished draft')
            ->assertDontSee('Draft content must remain private until publication.');

        $publishedPostId = (int) DB::table('tagore_social_posts')->where('title', 'QA published campus update')->value('id');
        $this->assertGreaterThan(0, $publishedPostId);
        $this->actingAs($this->owner)->get(route('tagore.feed.social.show', ['postId' => $publishedPostId]))
            ->assertOk()
            ->assertSee('QA published campus update')
            ->assertSee('A published update should appear in the dashboard live feed.');

        $this->actingAs($this->owner)->getJson(route('tagore.search', ['q' => 'operations']))
            ->assertOk()
            ->assertJsonStructure(['groups' => [['label', 'items']]])
            ->assertJsonFragment(['title' => 'All operations']);
    }

    public function test_parent_feed_hides_teacher_only_notices(): void
    {
        $institution = DB::table('tagore_institutions')
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('id')->first();
        $this->assertNotNull($institution);

        $parent = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 7,
            'status' => 'active',
            'name' => 'QA Feed Parent',
            'email' => 'qa-feed-parent-' . bin2hex(random_bytes(4)) . '@tagore-demo.local',
        ]);
        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'status' => 'active',
            'name' => 'QA Feed Student',
            'email' => 'qa-feed-student-' . bin2hex(random_bytes(4)) . '@tagore-demo.local',
        ]);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id' => $parent->id,
            'student_id' => $student->id,
            'relationship' => 'parent',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $academicYearId = (int) DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->orderByDesc('id')->value('id');
        $this->assertGreaterThan(0, $academicYearId);
        foreach (['school', 'teacher'] as $type) {
            DB::table('notice_board')->insert([
                'school_id' => $institution->school_id,
                'academic_year_id' => $academicYearId,
                'standardLink_id' => null,
                'background_id' => null,
                'type' => $type,
                'title' => $type === 'school' ? 'QA family-visible announcement' : 'QA teacher-only announcement',
                'publish_date' => now()->subMinute(),
                'expire_date' => now()->addDays(7),
                'description' => 'Audience scope verification for ' . $type . ' notice.',
                'attachment_file' => null,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($parent)
            ->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertSee('QA family-visible announcement')
            ->assertDontSee('QA teacher-only announcement');

        $familyNoticeId = (int) DB::table('notice_board')->where('title', 'QA family-visible announcement')->value('id');
        $teacherNoticeId = (int) DB::table('notice_board')->where('title', 'QA teacher-only announcement')->value('id');
        $this->assertGreaterThan(0, $familyNoticeId);
        $this->assertGreaterThan(0, $teacherNoticeId);
        $this->actingAs($parent)->get(route('tagore.feed.notice.show', ['noticeId' => $familyNoticeId]))
            ->assertOk()->assertSee('QA family-visible announcement');
        $this->actingAs($parent)->get(route('tagore.feed.notice.show', ['noticeId' => $teacherNoticeId]))
            ->assertNotFound();
    }

    private function secondActiveInstitution(): int
    {
        $activeIds = DB::table('tagore_institutions')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id');

        if ($activeIds->count() >= 2) {
            return (int) $activeIds->get(1);
        }

        $suffix = bin2hex(random_bytes(5));
        $schoolId = DB::table('schools')->insertGetId([
            'name' => 'Owner Platform QA School ' . $suffix,
            'email' => 'owner-platform-' . $suffix . '@tagore-demo.local',
            'status' => 1,
            'slug' => 'owner-platform-' . $suffix,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $groupId = (int) DB::table('tagore_groups')->where('code', 'TAGORE')->value('id');

        return (int) DB::table('tagore_institutions')->insertGetId([
            'tagore_group_id' => $groupId,
            'school_id' => $schoolId,
            'code' => 'OWNER-QA-' . strtoupper($suffix),
            'display_name' => 'Owner Platform QA Institution',
            'type' => 'school',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

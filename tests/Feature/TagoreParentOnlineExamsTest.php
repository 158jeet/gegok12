<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreParentOnlineExamsTest extends TestCase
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

    private function createExam(int $institutionId, int $ownerId, string $title): int
    {
        return (int) DB::table('tagore_cbt_exams')->insertGetId([
            'institution_id' => $institutionId,
            'title' => $title,
            'exam_track' => 'SCHOOL',
            'duration_minutes' => 30,
            'shuffle_questions' => false,
            'shuffle_options' => false,
            'status' => 'published',
            'created_by' => $ownerId,
            'published_by' => $ownerId,
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createAttempt(int $examId, int $studentId, string $status, ?float $score = null, int $attemptNo = 1): int
    {
        return (int) DB::table('tagore_cbt_attempts')->insertGetId([
            'exam_id' => $examId,
            'student_id' => $studentId,
            'attempt_no' => $attemptNo,
            'status' => $status,
            'started_at' => now()->subMinutes(20),
            'expires_at' => now()->addMinutes(10),
            'submitted_at' => $status === 'submitted' ? now()->subMinutes(2) : null,
            'score' => $score,
            'max_score' => $status === 'submitted' ? 100 : null,
            'accuracy' => $status === 'submitted' ? 78 : null,
            'correct_count' => $status === 'submitted' ? 39 : null,
            'wrong_count' => $status === 'submitted' ? 11 : null,
            'unanswered_count' => $status === 'submitted' ? 0 : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_parent_sees_only_linked_child_attempt_progress_and_no_exam_answer_payload(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')
            ->where('school_id', $student->school_id)->where('status', 'active')->value('id');
        $this->assertGreaterThan(0, $institutionId);

        DB::table('tagore_parent_students')->updateOrInsert(
            ['parent_user_id' => $parent->id, 'student_id' => $student->id],
            ['relationship' => 'Parent', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]
        );

        $examId = $this->createExam($institutionId, (int) $owner->id, 'Parent Online Progress QA');
        $this->createAttempt($examId, (int) $student->id, 'submitted', 78);
        $this->createAttempt($examId, (int) $student->id, 'in_progress', null, 2);

        $unlinked = User::factory()->create([
            'school_id' => $student->school_id,
            'usergroup_id' => 6,
            'name' => 'Unlinked QA Student',
            'email' => 'unlinked-online-exam-' . bin2hex(random_bytes(4)) . '@tagore-demo.local',
        ]);
        $foreignExamId = $this->createExam($institutionId, (int) $owner->id, 'Unlinked Child Secret Exam');
        $this->createAttempt($foreignExamId, (int) $unlinked->id, 'submitted', 99);

        $this->actingAs($parent)->get(route('tagore.parent.online-exams'))
            ->assertOk()
            ->assertSee('Online exam progress')
            ->assertSee('Parent Online Progress QA')
            ->assertSee('78.00 / 100.00')
            ->assertSee('In Progress')
            ->assertDontSee('Unlinked Child Secret Exam')
            ->assertDontSee('answer_key_json')
            ->assertDontSee('options_json');

        $this->actingAs($owner)->get(route('tagore.parent.online-exams'))->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreSurveyAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_survey_results_are_aggregated_and_do_not_expose_anonymous_or_free_text_responses(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $surveyId = DB::table('tagore_surveys')->insertGetId([
            'institution_id' => $institution->id,
            'title' => 'QA anonymous survey analytics',
            'questions_json' => json_encode([
                ['id' => 'rating', 'text' => 'Rate the class', 'type' => 'rating'],
                ['id' => 'comment', 'text' => 'Private comment', 'type' => 'text'],
            ]),
            'anonymous' => 1,
            'status' => 'published',
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([
            ['rating' => 5, 'comment' => 'PRIVATE-ANSWER-ALPHA'],
            ['rating' => 4, 'comment' => 'PRIVATE-ANSWER-BETA'],
            ['rating' => 5, 'comment' => 'PRIVATE-ANSWER-GAMMA'],
        ] as $answers) {
            DB::table('tagore_survey_responses')->insert([
                'survey_id' => $surveyId,
                'user_id' => null,
                'answers_json' => json_encode($answers),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($owner)->get(route('tagore.learning.survey.results', $surveyId))
            ->assertOk()
            ->assertSee('3', false)
            ->assertSee('Rate the class')
            ->assertSee('5')
            ->assertSee('2')
            ->assertSee('4')
            ->assertSee('Anonymous')
            ->assertSee('Free-text answers are intentionally not displayed')
            ->assertDontSee('PRIVATE-ANSWER-ALPHA')
            ->assertDontSee('PRIVATE-ANSWER-BETA')
            ->assertDontSee('PRIVATE-ANSWER-GAMMA');
    }

    public function test_non_anonymous_survey_response_is_institution_scoped_and_single_use(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $student = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6,
            'name' => 'QA Survey Student', 'email' => 'survey-student-'.uniqid().'@tagore-demo.local',
        ]);
        $surveyId = DB::table('tagore_surveys')->insertGetId([
            'institution_id' => $institution->id, 'title' => 'Single-use survey',
            'questions_json' => json_encode([['id' => 'q1', 'text' => 'Rate', 'type' => 'rating']]),
            'anonymous' => 0, 'status' => 'published', 'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $payload = ['answers_json' => json_encode(['q1' => 5])];
        $this->actingAs($student)->postJson(route('tagore.learning.survey.respond', $surveyId), $payload)
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('tagore_survey_responses', [
            'survey_id' => $surveyId, 'user_id' => $student->id,
        ]);
        $this->actingAs($student)->postJson(route('tagore.learning.survey.respond', $surveyId), $payload)
            ->assertStatus(409);
    }

    public function test_expired_role_assignment_cannot_submit_a_survey_response(): void
    {
        $principal = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $principal->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $surveyId = DB::table('tagore_surveys')->insertGetId([
            'institution_id' => $institution->id, 'title' => 'Expired role survey',
            'questions_json' => json_encode([['id' => 'q1', 'text' => 'Rate', 'type' => 'rating']]),
            'anonymous' => 0, 'status' => 'published', 'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('tagore_user_roles')->where('user_id', $principal->id)
            ->where('status', 'active')->update(['end_date' => today()->subDay()->toDateString()]);

        $this->actingAs($principal)->postJson(route('tagore.learning.survey.respond', $surveyId), [
            'answers_json' => json_encode(['q1' => 5]),
        ])->assertForbidden();
        $this->assertDatabaseMissing('tagore_survey_responses', [
            'survey_id' => $surveyId, 'user_id' => $principal->id,
        ]);
    }

    public function test_survey_results_are_institution_scoped(): void
    {
        $principal = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $assignedInstitutionIds = DB::table('tagore_user_roles')
            ->where('user_id', $principal->id)->where('status', 'active')
            ->whereNotNull('institution_id')->pluck('institution_id')->all();
        $otherInstitution = DB::table('tagore_institutions')
            ->where('status', 'active')->whereNull('deleted_at')
            ->whereNotIn('id', $assignedInstitutionIds)->first();

        if (!$otherInstitution) {
            $this->markTestSkipped('No active institution outside the principal assignments is seeded for the scope test.');
        }

        $surveyId = DB::table('tagore_surveys')->insertGetId([
            'institution_id' => $otherInstitution->id,
            'title' => 'Out of scope survey',
            'questions_json' => json_encode([['id' => 'q1', 'text' => 'Question', 'type' => 'rating']]),
            'anonymous' => 1,
            'status' => 'published',
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($principal)->get(route('tagore.learning.survey.results', $surveyId))->assertNotFound();
    }
}

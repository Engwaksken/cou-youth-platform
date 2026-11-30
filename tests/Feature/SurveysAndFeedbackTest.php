<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\FeedbackSubmission;
use App\Models\GuardianConsent;
use App\Models\OrganisationUnit;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurveysAndFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'super_admin', ?int $unitId = null): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'organisation_unit_id' => $unitId, 'is_active' => true]);

        return $user;
    }

    private function youth(string $category = 'youth', ?int $unitId = null): User
    {
        $user = User::factory()->create();
        YouthProfile::create(['user_id' => $user->id, 'organisation_unit_id' => $unitId, 'date_of_birth' => $category === 'teen' ? now()->subYears(15) : now()->subYears(20), 'age_category' => $category, 'interests' => []]);

        return $user;
    }

    private function survey(array $overrides = []): Survey
    {
        $survey = Survey::query()->create(array_merge(['title' => 'Youth Week Survey', 'status' => 'open', 'audience_age_category' => 'all', 'is_anonymous' => true], $overrides));
        $survey->questions()->createMany([
            ['position' => 1, 'type' => 'single_choice', 'prompt' => 'Favourite session?', 'options' => ['Worship', 'Talks', 'Games'], 'is_required' => true],
            ['position' => 2, 'type' => 'rating', 'prompt' => 'How was the week?', 'is_required' => true],
            ['position' => 3, 'type' => 'text', 'prompt' => 'Anything else?', 'is_required' => false],
        ]);

        return $survey->load('questions');
    }

    /** @return array<int, mixed> */
    private function answers(Survey $survey, string $choice = 'Worship', string $rating = '5', string $text = 'Loved it'): array
    {
        [$q1, $q2, $q3] = $survey->questions->all();

        return [$q1->id => $choice, $q2->id => $rating, $q3->id => $text];
    }

    // Admin building

    public function test_admin_creates_a_survey_from_question_rows_and_blank_rows_are_skipped(): void
    {
        $this->actingAs($this->admin())->post(route('admin.surveys.store'), [
            'title' => 'Camp Feedback', 'status' => 'open', 'audience_age_category' => 'all', 'is_anonymous' => '1',
            'questions' => [
                ['prompt' => 'Which day?', 'type' => 'multiple_choice', 'options' => "Friday\nSaturday\n\nSunday", 'is_required' => '1'],
                ['prompt' => '', 'type' => 'text'],
                ['prompt' => 'Rate the food', 'type' => 'rating', 'is_required' => '0'],
            ],
        ])->assertRedirect(route('admin.surveys.index'));

        $survey = Survey::query()->with('questions')->firstOrFail();
        $this->assertCount(2, $survey->questions);
        $this->assertSame(['Friday', 'Saturday', 'Sunday'], $survey->questions[0]->options);
        $this->assertFalse($survey->questions[1]->is_required);
    }

    public function test_builder_saves_cards_in_submitted_order_with_option_lists_and_new_types(): void
    {
        $this->actingAs($this->admin())->post(route('admin.surveys.store'), [
            '_survey_form' => 'new',
            'title' => 'Builder', 'status' => 'open', 'audience_age_category' => 'all', 'is_anonymous' => '1',
            // Keys arrive out of numeric order after dragging; the submitted order wins.
            'questions' => [
                3 => ['prompt' => 'Your name for the certificate', 'type' => 'short_text', 'help_text' => 'As it should be printed', 'is_required' => '1'],
                0 => ['prompt' => 'Which camp?', 'type' => 'dropdown', 'options' => ['North', ' ', 'South', 'North', 'East'], 'is_required' => '0'],
                1 => ['prompt' => 'When did you arrive?', 'type' => 'date', 'options' => ['ignored'], 'is_required' => '1'],
            ],
        ])->assertRedirect(route('admin.surveys.index'))->assertSessionHasNoErrors();

        $questions = Survey::query()->firstOrFail()->questions;
        $this->assertSame(['short_text', 'dropdown', 'date'], $questions->pluck('type')->all());
        $this->assertSame([1, 2, 3], $questions->pluck('position')->all());
        $this->assertSame('As it should be printed', $questions[0]->help_text);
        $this->assertSame(['North', 'South', 'East'], $questions[1]->options);
        $this->assertNull($questions[2]->options);
    }

    public function test_builder_page_renders_question_cards_and_keeps_input_after_an_error(): void
    {
        $admin = $this->admin();
        $this->survey();

        $this->actingAs($admin)->get(route('admin.surveys.index'))->assertOk()
            ->assertSee('data-survey-builder', false)
            ->assertSee('data-q-template', false)
            ->assertSee('Add question')
            ->assertSee('Favourite session?');

        $this->from(route('admin.surveys.index'))->post(route('admin.surveys.store'), [
            '_survey_form' => 'new', 'title' => 'Draft one', 'status' => 'draft', 'audience_age_category' => 'all',
            'questions' => [['prompt' => 'Keep me', 'type' => 'single_choice', 'options' => ['Only']]],
        ])->assertSessionHasErrors('questions.0.options');

        $this->get(route('admin.surveys.index'))->assertOk()
            ->assertSee('value="Keep me"', false)
            ->assertSee('value="Draft one"', false)
            ->assertSee('Give at least two options for: Keep me');
    }

    public function test_youth_answers_dropdown_short_answer_and_date_questions(): void
    {
        $survey = Survey::query()->create(['title' => 'Types', 'status' => 'open', 'audience_age_category' => 'all', 'is_anonymous' => false]);
        $survey->questions()->createMany([
            ['position' => 1, 'type' => 'dropdown', 'prompt' => 'Camp', 'options' => ['North', 'South'], 'is_required' => true],
            ['position' => 2, 'type' => 'short_text', 'prompt' => 'Name', 'help_text' => 'First name is fine', 'is_required' => true],
            ['position' => 3, 'type' => 'date', 'prompt' => 'Arrival', 'is_required' => true],
        ]);
        [$camp, $name, $date] = $survey->questions->all();
        $youth = $this->youth();

        $this->actingAs($youth)->get(route('youth.surveys.show', $survey))->assertOk()
            ->assertSee('First name is fine')->assertSee('<select name="answers['.$camp->id.']"', false)->assertSee('type="date"', false);

        $this->post(route('youth.surveys.submit', $survey), ['answers' => [$camp->id => 'West', $name->id => 'Ann', $date->id => '2026-02-30']])
            ->assertSessionHasErrors(['answers.'.$camp->id, 'answers.'.$date->id]);

        $this->post(route('youth.surveys.submit', $survey), ['answers' => [$camp->id => 'South', $name->id => 'Ann', $date->id => '2026-12-24']])
            ->assertRedirect(route('youth.surveys'));
        $this->assertDatabaseCount('survey_answers', 3);
    }

    public function test_choice_question_needs_two_options(): void
    {
        $this->actingAs($this->admin())->post(route('admin.surveys.store'), [
            'title' => 'Bad', 'status' => 'draft', 'audience_age_category' => 'all',
            'questions' => [['prompt' => 'Pick', 'type' => 'single_choice', 'options' => 'Only one']],
        ])->assertSessionHasErrors('questions.0.options');

        $this->assertDatabaseCount('surveys', 0);
    }

    public function test_questions_and_anonymity_lock_once_people_respond(): void
    {
        $survey = $this->survey();
        SurveyResponse::query()->create(['survey_id' => $survey->id, 'respondent_hash' => 'x', 'submitted_at' => now()]);

        $this->actingAs($this->admin())->put(route('admin.surveys.update', $survey), [
            'title' => 'Renamed', 'status' => 'closed', 'audience_age_category' => 'all', 'is_anonymous' => '0',
            'questions' => [['prompt' => 'Replaced', 'type' => 'text']],
        ])->assertSessionHasNoErrors();

        $survey->refresh();
        $this->assertSame('Renamed', $survey->title);
        $this->assertTrue($survey->is_anonymous);
        $this->assertSame('Favourite session?', $survey->questions()->first()->prompt);
    }

    // Youth answering

    public function test_youth_answers_an_anonymous_survey_once_without_their_name_being_stored(): void
    {
        $survey = $this->survey();
        $user = $this->youth();

        $this->actingAs($user)->get(route('youth.surveys'))->assertOk()->assertSee('Youth Week Survey')->assertSee('Take survey');
        $this->actingAs($user)->get(route('youth.surveys.show', $survey))->assertOk()->assertSee('Favourite session?');

        $this->actingAs($user)->post(route('youth.surveys.submit', $survey), ['answers' => $this->answers($survey)])
            ->assertRedirect(route('youth.surveys'));

        $response = SurveyResponse::query()->firstOrFail();
        $this->assertNull($response->user_id);
        $this->assertCount(3, $response->answers);

        $this->actingAs($user)->post(route('youth.surveys.submit', $survey), ['answers' => $this->answers($survey)])
            ->assertSessionHasErrors('survey');
        $this->assertDatabaseCount('survey_responses', 1);
        $this->actingAs($user)->get(route('youth.surveys'))->assertSee('Answered');
    }

    public function test_named_survey_records_the_respondent(): void
    {
        $survey = $this->survey(['is_anonymous' => false]);
        $user = $this->youth();

        $this->actingAs($user)->post(route('youth.surveys.submit', $survey), ['answers' => $this->answers($survey)]);

        $this->assertSame($user->id, SurveyResponse::query()->firstOrFail()->user_id);
    }

    public function test_invalid_and_missing_answers_are_rejected(): void
    {
        $survey = $this->survey();
        $user = $this->youth();
        [$q1, $q2] = $survey->questions->all();

        $this->actingAs($user)->post(route('youth.surveys.submit', $survey), ['answers' => [$q1->id => 'Not an option', $q2->id => '9']])
            ->assertSessionHasErrors(['answers.'.$q1->id, 'answers.'.$q2->id]);

        $this->actingAs($user)->post(route('youth.surveys.submit', $survey), ['answers' => []])
            ->assertSessionHasErrors(['answers.'.$q1->id, 'answers.'.$q2->id]);

        $this->assertDatabaseCount('survey_responses', 0);
    }

    public function test_audience_church_unit_and_open_window_are_enforced(): void
    {
        $diocese = OrganisationUnit::query()->create(['name' => 'Diocese', 'type' => 'diocese']);
        $parish = OrganisationUnit::query()->create(['name' => 'Parish', 'type' => 'parish', 'parent_id' => $diocese->id]);
        $elsewhere = OrganisationUnit::query()->create(['name' => 'Elsewhere', 'type' => 'diocese']);
        $user = $this->youth('youth', $parish->id);

        $dioceseSurvey = $this->survey(['title' => 'Diocese Survey', 'organisation_unit_id' => $diocese->id]);
        $this->survey(['title' => 'Other Diocese Survey', 'organisation_unit_id' => $elsewhere->id]);
        $this->survey(['title' => 'Teens Only Survey', 'audience_age_category' => 'teen']);
        $this->survey(['title' => 'Draft Survey', 'status' => 'draft']);
        $closed = $this->survey(['title' => 'Expired Survey', 'closes_at' => now()->subDay()]);

        $this->actingAs($user)->get(route('youth.surveys'))
            ->assertOk()
            ->assertSee('Diocese Survey')
            ->assertDontSee('Other Diocese Survey')
            ->assertDontSee('Teens Only Survey')
            ->assertDontSee('Draft Survey')
            ->assertDontSee('Expired Survey');

        $this->actingAs($user)->get(route('youth.surveys.show', $dioceseSurvey))->assertOk();
        $this->actingAs($user)->post(route('youth.surveys.submit', $closed), ['answers' => $this->answers($closed)])->assertNotFound();
    }

    public function test_teen_awaiting_consent_cannot_answer_surveys(): void
    {
        config(['cou_auth.require_guardian_consent' => true]);
        $teen = $this->youth('teen');
        GuardianConsent::create(['user_id' => $teen->id, 'guardian_name' => 'Parent', 'relationship' => 'Father', 'guardian_phone' => '256701300400', 'status' => 'pending']);
        $survey = $this->survey();

        $this->actingAs($teen)->post(route('youth.surveys.submit', $survey), ['answers' => $this->answers($survey)])
            ->assertSessionHasErrors('guardian_consent');
        $this->assertDatabaseCount('survey_responses', 0);
    }

    // Results

    public function test_anonymous_results_stay_hidden_below_the_threshold(): void
    {
        $survey = $this->survey();
        $admin = $this->admin();

        foreach (['Worship', 'Talks'] as $choice) {
            $this->actingAs($this->youth())->post(route('youth.surveys.submit', $survey), ['answers' => $this->answers($survey, $choice, '4', 'Secret '.$choice)]);
        }

        $this->actingAs($admin)->get(route('admin.surveys.results', $survey))
            ->assertOk()
            ->assertSee('appear once at least 3 people')
            ->assertDontSee('Secret Worship');

        $this->actingAs($this->youth())->post(route('youth.surveys.submit', $survey), ['answers' => $this->answers($survey, 'Worship', '5', 'Third answer')]);

        $this->actingAs($admin)->get(route('admin.surveys.results', $survey))
            ->assertOk()
            ->assertSee('Average: 4.3 / 5')
            ->assertSee('Secret Worship')
            ->assertSee('Third answer');
    }

    public function test_scoped_admin_cannot_view_another_units_results(): void
    {
        $mine = OrganisationUnit::query()->create(['name' => 'Mine', 'type' => 'parish']);
        $other = OrganisationUnit::query()->create(['name' => 'Other', 'type' => 'parish']);
        $survey = $this->survey(['organisation_unit_id' => $other->id]);

        $this->actingAs($this->admin('parish_admin', $mine->id))->get(route('admin.surveys.results', $survey))->assertForbidden();
    }

    // Feedback

    public function test_feedback_is_saved_and_harmful_content_is_flagged_and_listed_first(): void
    {
        $unit = OrganisationUnit::query()->create(['name' => 'Parish', 'type' => 'parish']);
        $user = $this->youth('youth', $unit->id);

        $this->actingAs($user)->post(route('youth.feedback.store'), ['category' => 'suggestion', 'message' => 'More football please'])
            ->assertRedirect(route('youth.feedback'));
        $this->actingAs($user)->post(route('youth.feedback.store'), ['category' => 'other', 'message' => 'A leader has been abusing a friend of mine'])
            ->assertRedirect();

        $this->assertFalse(FeedbackSubmission::query()->where('message', 'More football please')->firstOrFail()->requires_safeguarding_review);
        $flagged = FeedbackSubmission::query()->where('requires_safeguarding_review', true)->firstOrFail();
        $this->assertSame($unit->id, $flagged->organisation_unit_id);

        $this->actingAs($this->admin('safeguarding_officer', $unit->id))->get(route('admin.feedback.index'))
            ->assertOk()
            ->assertSeeInOrder(['A leader has been abusing', 'More football please']);
    }

    public function test_teen_awaiting_consent_can_still_send_feedback(): void
    {
        config(['cou_auth.require_guardian_consent' => true]);
        $teen = $this->youth('teen');
        GuardianConsent::create(['user_id' => $teen->id, 'guardian_name' => 'Parent', 'relationship' => 'Father', 'guardian_phone' => '256701300400', 'status' => 'pending']);

        $this->actingAs($teen)->post(route('youth.feedback.store'), ['category' => 'problem', 'message' => 'The app is slow'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('feedback_submissions', 1);
    }

    public function test_admin_updates_feedback_status(): void
    {
        $feedback = FeedbackSubmission::query()->create(['category' => 'problem', 'message' => 'Broken link', 'status' => 'new']);

        $this->actingAs($this->admin())->put(route('admin.feedback.update', $feedback), ['status' => 'closed', 'admin_notes' => 'Fixed'])
            ->assertSessionHasNoErrors();

        $this->assertSame('closed', $feedback->fresh()->status);
    }
}

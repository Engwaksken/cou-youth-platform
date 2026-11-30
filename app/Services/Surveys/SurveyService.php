<?php

declare(strict_types=1);

namespace App\Services\Surveys;

use App\Models\OrganisationUnit;
use App\Models\Survey;
use App\Models\SurveyQuestion;
use App\Models\SurveyResponse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SurveyService
{
    /** Surveys open now that this member is in the audience for. */
    public function eligibleQuery(User $user): Builder
    {
        $profile = $user->youthProfile;
        $unitIds = $this->unitAndAncestors($profile?->organisation_unit_id);

        return Survey::query()
            ->openNow()
            ->where(fn (Builder $q) => $q->where('audience_age_category', 'all')
                ->when($profile?->age_category, fn (Builder $q2, string $category) => $q2->orWhere('audience_age_category', $category)))
            ->where(fn (Builder $q) => $q->whereNull('organisation_unit_id')->orWhereIn('organisation_unit_id', $unitIds));
    }

    public function isEligible(Survey $survey, User $user): bool
    {
        return $this->eligibleQuery($user)->whereKey($survey->id)->exists();
    }

    /**
     * Validates and stores one member's answers. Anonymous surveys keep no link to the member;
     * the keyed hash only stops a second response.
     *
     * @param  array<int|string, mixed>  $input  answers keyed by question id
     */
    public function submit(Survey $survey, User $user, array $input): SurveyResponse
    {
        $survey->loadMissing('questions');
        $answers = [];
        $errors = [];

        foreach ($survey->questions as $question) {
            $raw = $input[$question->id] ?? null;
            $value = $this->normalise($question, $raw);

            if ($value === null) {
                if ($question->is_required) {
                    $errors['answers.'.$question->id] = 'Please answer: '.$question->prompt;
                }

                continue;
            }

            if ($value === false) {
                $errors['answers.'.$question->id] = 'That answer is not one of the options for: '.$question->prompt;

                continue;
            }

            $answers[$question->id] = $value;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $hash = $survey->respondentHash($user);

        return DB::transaction(function () use ($survey, $user, $answers, $hash): SurveyResponse {
            if (SurveyResponse::query()->where('survey_id', $survey->id)->where('respondent_hash', $hash)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['survey' => 'You have already answered this survey. Thank you!']);
            }

            $response = SurveyResponse::query()->create([
                'survey_id' => $survey->id,
                'user_id' => $survey->is_anonymous ? null : $user->id,
                'respondent_hash' => $hash,
                'submitted_at' => now(),
            ]);

            foreach ($answers as $questionId => $value) {
                $response->answers()->create(['survey_question_id' => $questionId, 'value' => $value]);
            }

            return $response;
        });
    }

    /**
     * Per-question summary for admins.
     *
     * @return Collection<int, array{question: SurveyQuestion, answered: int, counts?: array<string, int>, average?: float|null, texts?: list<string>}>
     */
    public function results(Survey $survey): Collection
    {
        $survey->loadMissing('questions.answers');

        return $survey->questions->map(function (SurveyQuestion $question): array {
            $values = $question->answers->pluck('value');
            $row = ['question' => $question, 'answered' => $values->count()];

            if ($question->hasOptions()) {
                $counts = array_fill_keys($question->options ?? [], 0);
                foreach ($values as $value) {
                    foreach ((array) $value as $choice) {
                        if (array_key_exists($choice, $counts)) {
                            $counts[$choice]++;
                        }
                    }
                }
                $row['counts'] = $counts;
            } elseif ($question->type === 'rating') {
                $ratings = $values->map(fn ($v) => (int) (is_array($v) ? ($v[0] ?? 0) : $v))->filter();
                $row['counts'] = collect(range(1, 5))->mapWithKeys(fn (int $n) => [(string) $n => $ratings->filter(fn ($r) => $r === $n)->count()])->all();
                $row['average'] = $ratings->isEmpty() ? null : round($ratings->avg(), 1);
            } else {
                $row['texts'] = $values->map(fn ($v) => (string) (is_array($v) ? ($v[0] ?? '') : $v))->filter()->shuffle()->values()->all();
            }

            return $row;
        });
    }

    /** @return mixed null when unanswered, false when invalid, otherwise the value to store */
    private function normalise(SurveyQuestion $question, mixed $raw): mixed
    {
        return match ($question->type) {
            'single_choice', 'dropdown' => blank($raw) ? null : (in_array((string) $raw, $question->options ?? [], true) ? [(string) $raw] : false),
            'multiple_choice' => $this->normaliseMany($question, $raw),
            'rating' => blank($raw) ? null : (in_array((int) $raw, [1, 2, 3, 4, 5], true) && (string) (int) $raw === (string) $raw ? [(int) $raw] : false),
            'date' => $this->normaliseDate($raw),
            'short_text' => blank($raw) || ! is_string($raw) ? null : [mb_substr(trim($raw), 0, 300)],
            default => blank($raw) || ! is_string($raw) ? null : [mb_substr(trim($raw), 0, 2000)],
        };
    }

    private function normaliseDate(mixed $raw): mixed
    {
        if (blank($raw)) {
            return null;
        }
        if (! is_string($raw) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $raw));

        return checkdate($m, $d, $y) ? [$raw] : false;
    }

    private function normaliseMany(SurveyQuestion $question, mixed $raw): mixed
    {
        $choices = array_values(array_filter(array_map('strval', (array) $raw), fn ($c) => $c !== ''));
        if ($choices === []) {
            return null;
        }

        return array_diff($choices, $question->options ?? []) === [] ? array_values(array_unique($choices)) : false;
    }

    /** @return list<int> */
    private function unitAndAncestors(?int $unitId): array
    {
        $ids = [];
        $guard = 0;
        while ($unitId !== null && $guard++ < 20) {
            $ids[] = $unitId;
            $parent = OrganisationUnit::query()->whereKey($unitId)->value('parent_id');
            $unitId = $parent === null ? null : (int) $parent;
        }

        return $ids;
    }
}

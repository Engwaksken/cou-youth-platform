<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Survey;
use App\Models\SurveyQuestion;
use App\Services\Access\HierarchyScopeService;
use App\Services\Surveys\SurveyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class SurveyController extends Controller
{
    public function __construct(
        private readonly HierarchyScopeService $scope,
        private readonly SurveyService $surveys,
    ) {}

    public function index(Request $request): View
    {
        $surveys = Survey::query()
            ->tap(fn ($q) => $this->scope->scopeQuery($q, $request->user()))
            ->with(['organisationUnit', 'questions'])
            ->withCount('responses')
            ->latest()
            ->paginate(15);

        return view('admin.surveys.index', compact('surveys'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedSurvey($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);
        $questions = $this->validatedQuestions($request);

        DB::transaction(function () use ($data, $questions, $request): void {
            $survey = Survey::query()->create($data + ['created_by' => $request->user()->id]);
            $survey->questions()->createMany($questions);
        });

        return redirect()->route('admin.surveys.index')->with('success', 'Survey saved.');
    }

    public function update(Request $request, Survey $survey): RedirectResponse
    {
        $this->authoriseUnit($request, $survey->organisation_unit_id);
        $data = $this->validatedSurvey($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        $hasResponses = $survey->responses()->exists();
        // Anonymity is a promise to people who already answered, so it can't be switched off later.
        if ($hasResponses) {
            $data['is_anonymous'] = $survey->is_anonymous;
        }

        $questions = $hasResponses ? null : $this->validatedQuestions($request);

        DB::transaction(function () use ($survey, $data, $questions): void {
            $survey->update($data);
            if ($questions !== null) {
                $survey->questions()->delete();
                $survey->questions()->createMany($questions);
            }
        });

        return back()->with('success', $hasResponses
            ? 'Survey updated. Questions and anonymity are locked because people have already responded.'
            : 'Survey updated.');
    }

    public function results(Request $request, Survey $survey): View
    {
        $this->authoriseUnit($request, $survey->organisation_unit_id);

        $responseCount = $survey->responses()->count();
        $hidden = $survey->is_anonymous && $responseCount < Survey::ANONYMITY_THRESHOLD;

        return view('admin.surveys.results', [
            'survey' => $survey,
            'responseCount' => $responseCount,
            'hidden' => $hidden,
            'results' => $hidden ? collect() : $this->surveys->results($survey),
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedSurvey(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'status' => ['required', Rule::in(array_keys(Survey::STATUSES))],
            'audience_age_category' => ['required', Rule::in(array_keys(Survey::AUDIENCES))],
            'organisation_unit_id' => ['nullable', 'exists:organisation_units,id'],
            'is_anonymous' => ['boolean'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after:opens_at'],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function validatedQuestions(Request $request): array
    {
        $request->validate([
            'questions' => ['required', 'array', 'max:100'],
            'questions.*.prompt' => ['nullable', 'string', 'max:500'],
            'questions.*.help_text' => ['nullable', 'string', 'max:500'],
            'questions.*.type' => ['nullable', Rule::in(array_keys(SurveyQuestion::TYPES))],
            // The builder sends one input per option; a newline-separated string is still accepted.
            'questions.*.options' => ['nullable'],
            'questions.*.options.*' => ['nullable', 'string', 'max:200'],
            'questions.*.is_required' => ['nullable', 'boolean'],
        ]);

        $rows = [];
        // Questions are saved in the order they arrive, which is their order on the builder.
        foreach ((array) $request->input('questions', []) as $index => $question) {
            $prompt = trim((string) ($question['prompt'] ?? ''));
            if ($prompt === '') {
                continue;
            }

            $type = (string) ($question['type'] ?? 'text');
            $options = null;
            if (in_array($type, SurveyQuestion::OPTION_TYPES, true)) {
                $raw = $question['options'] ?? [];
                $list = is_array($raw) ? $raw : preg_split('/\R/', (string) $raw);
                $options = array_values(array_unique(array_filter(array_map(fn ($o) => trim((string) $o), $list), fn ($o) => $o !== '')));
                if (count($options) < 2) {
                    throw ValidationException::withMessages(["questions.{$index}.options" => 'Give at least two options for: '.$prompt]);
                }
                if (count($options) > SurveyQuestion::MAX_OPTIONS) {
                    throw ValidationException::withMessages(["questions.{$index}.options" => 'Use at most '.SurveyQuestion::MAX_OPTIONS.' options for: '.$prompt]);
                }
            }

            $help = trim((string) ($question['help_text'] ?? ''));
            $rows[] = [
                'position' => count($rows) + 1,
                'type' => $type,
                'prompt' => $prompt,
                'help_text' => $help === '' ? null : $help,
                'options' => $options,
                'is_required' => filter_var($question['is_required'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['questions' => 'Add at least one question.']);
        }

        return $rows;
    }

    private function authoriseUnit(Request $request, mixed $unitId): void
    {
        $normalised = $unitId === null || $unitId === '' ? null : (int) $unitId;
        abort_unless($this->scope->canManage($request->user(), $normalised), 403);
    }
}

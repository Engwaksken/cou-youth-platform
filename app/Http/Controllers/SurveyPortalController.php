<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\FeedbackSubmission;
use App\Models\Survey;
use App\Services\Safeguarding\PrayerSafeguardingScreen;
use App\Services\Surveys\SurveyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Youth-facing surveys and the feedback form. */
final class SurveyPortalController extends Controller
{
    public function __construct(private readonly SurveyService $surveys) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $open = $this->surveys->eligibleQuery($user)->withCount('questions')->orderBy('closes_at')->get();
        $answered = $open->filter(fn (Survey $survey) => $survey->hasResponseFrom($user))->pluck('id')->all();

        return view('youth.surveys', compact('open', 'answered'));
    }

    public function show(Request $request, Survey $survey): View|RedirectResponse
    {
        abort_unless($this->surveys->isEligible($survey, $request->user()), 404);

        if ($survey->hasResponseFrom($request->user())) {
            return redirect()->route('youth.surveys')->with('success', 'You have already answered "'.$survey->title.'". Thank you!');
        }

        $survey->load('questions');

        return view('youth.survey-show', compact('survey'));
    }

    public function submit(Request $request, Survey $survey): RedirectResponse
    {
        abort_unless($this->surveys->isEligible($survey, $request->user()), 404);

        $this->surveys->submit($survey, $request->user(), (array) $request->input('answers', []));

        return redirect()->route('youth.surveys')->with('success', 'Thank you! Your answers have been recorded.');
    }

    public function feedback(): View
    {
        return view('youth.feedback');
    }

    public function storeFeedback(Request $request, PrayerSafeguardingScreen $screen): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(FeedbackSubmission::CATEGORIES))],
            'message' => ['required', 'string', 'max:3000'],
            'page_url' => ['nullable', 'string', 'max:500'],
        ]);

        $message = trim($data['message']);

        FeedbackSubmission::query()->create([
            'user_id' => $request->user()->id,
            'organisation_unit_id' => $request->user()->youthProfile?->organisation_unit_id,
            'category' => $data['category'],
            'message' => $message,
            'page_url' => $data['page_url'] ?? null,
            'requires_safeguarding_review' => $screen->requiresReview($message),
            'status' => 'new',
        ]);

        return redirect()->route('youth.feedback')->with('success', 'Thank you for your feedback. The youth team reads every message.');
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DailyVerse;
use App\Services\Engagement\DailyVerseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class DailyVerseController extends Controller
{
    public function __construct(private DailyVerseService $verses) {}

    public function index(Request $request): View
    {
        $settings = $this->verses->settings();
        $translation = array_key_exists((string) $request->query('translation'), DailyVerse::TRANSLATIONS)
            ? (string) $request->query('translation')
            : $settings['translation'];

        return view('admin.daily-verse.index', [
            'settings' => $settings,
            'today' => $this->verses->today(),
            'usesBuiltIn' => $this->verses->usesBuiltIn(),
            'filter' => $translation,
            'verses' => DailyVerse::query()->where('translation', $translation)
                ->orderByRaw('CASE WHEN show_on IS NULL THEN 1 ELSE 0 END')->orderBy('show_on')->latest('id')
                ->paginate(20)->withQueryString(),
            'counts' => DailyVerse::query()->where('is_active', true)->selectRaw('translation, COUNT(*) as total')->groupBy('translation')->pluck('total', 'translation'),
            'places' => DailyVerseService::PLACES,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => 'sometimes|boolean',
            'translation' => ['required', Rule::in(array_keys(DailyVerse::TRANSLATIONS))],
            'places' => 'nullable|array',
            'places.*' => [Rule::in(array_keys(DailyVerseService::PLACES))],
        ]);
        $this->verses->saveSettings($request->boolean('enabled'), $data['translation'], $data['places'] ?? []);

        return redirect()->route('admin.daily-verse.index')->with('success', $request->boolean('enabled')
            ? 'Daily Bible Verse is on, in the '.DailyVerse::labelFor($data['translation']).'.'
            : 'Daily Bible Verse is off.');
    }

    /** Adds one verse, or several references at once for translations whose text can be fetched. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'translation' => ['required', Rule::in(array_keys(DailyVerse::TRANSLATIONS))],
            'reference' => 'required|string|max:2000',
            'text' => 'nullable|string|max:3000',
            'show_on' => 'nullable|date',
        ], [], ['reference' => 'reference', 'show_on' => 'date']);

        $references = collect(preg_split('/\R/u', $data['reference']) ?: [])->map(fn ($r) => trim($r))->filter()->values();
        $text = trim((string) ($data['text'] ?? ''));

        // Typed text belongs to a single reference.
        if ($text !== '') {
            if ($references->count() > 1) {
                return back()->withInput()->withErrors(['reference' => 'Enter one reference when you type the verse text.']);
            }
            $this->create($references->first(), $data['translation'], $text, $data['show_on'] ?? null, $request);

            return back()->with('success', 'Verse added.');
        }

        if (! DailyVerse::canFetch($data['translation'])) {
            return back()->withInput()->withErrors(['text' => 'Type or paste the verse text: the '.DailyVerse::labelFor($data['translation']).' is under copyright, so it cannot be filled in automatically.']);
        }
        if ($references->count() > 15) {
            return back()->withInput()->withErrors(['reference' => 'Add up to 15 references at a time.']);
        }

        $added = 0;
        $failed = [];
        foreach ($references as $reference) {
            $fetched = $this->verses->fetchText($reference, $data['translation']);
            if ($fetched === null) {
                $failed[] = $reference;
                continue;
            }
            $this->create($reference, $data['translation'], $fetched, $references->count() === 1 ? ($data['show_on'] ?? null) : null, $request);
            $added++;
        }

        $message = $added === 1 ? '1 verse added.' : $added.' verses added.';
        if ($failed !== []) {
            return back()->withInput(['translation' => $data['translation'], 'reference' => implode("\n", $failed)])
                ->with($added > 0 ? 'success' : 'error', $message)
                ->withErrors(['reference' => 'These references could not be found: '.implode(', ', $failed).'. Check the spelling (e.g. John 3:16) or type the text.']);
        }

        return back()->with('success', $message);
    }

    public function update(Request $request, DailyVerse $verse): RedirectResponse
    {
        $data = $request->validate([
            'reference' => 'required|string|max:120',
            'text' => 'required|string|max:3000',
            'show_on' => 'nullable|date',
            'is_active' => 'sometimes|boolean',
        ]);
        $verse->update([...$data, 'is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Verse updated.');
    }

    public function destroy(DailyVerse $verse): RedirectResponse
    {
        $verse->delete();

        return back()->with('success', 'Verse deleted.');
    }

    private function create(string $reference, string $translation, string $text, ?string $showOn, Request $request): DailyVerse
    {
        return DailyVerse::create([
            'reference' => mb_substr($reference, 0, 120),
            'translation' => $translation,
            'text' => $text,
            'show_on' => $showOn,
            'is_active' => true,
            'created_by' => $request->user()?->id,
        ]);
    }
}

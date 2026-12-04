<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AcademyCertification;
use App\Models\AcademyTrack;
use App\Models\Mentorship;
use App\Models\MentorshipCheckin;
use App\Services\Academy\AcademyProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AcademyPortalController extends Controller
{
    public function __construct(private readonly AcademyProgress $progress) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $tracks = AcademyTrack::query()
            ->where('is_published', true)
            ->with(['courses', 'organisationUnit'])
            ->orderByRaw("CASE level WHEN 'foundation' THEN 0 WHEN 'intermediate' THEN 1 ELSE 2 END")
            ->orderBy('title')
            ->get();

        $certifications = AcademyCertification::query()
            ->where('user_id', $user->id)
            ->whereIn('academy_track_id', $tracks->pluck('id'))
            ->get()
            ->keyBy('academy_track_id');

        $progress = $tracks->mapWithKeys(fn (AcademyTrack $track) => [$track->id => $this->progress->for($track, $user)]);

        return view('youth.academy', compact('tracks', 'certifications', 'progress'));
    }

    public function requestCertification(Request $request, AcademyTrack $track): RedirectResponse
    {
        abort_unless($track->is_published, 404);
        $user = $request->user();

        if (! $this->progress->for($track, $user)['complete']) {
            return back()->withErrors(['certification' => 'Finish every course and quiz in this track before requesting your certificate.']);
        }

        $existing = AcademyCertification::query()->where('academy_track_id', $track->id)->where('user_id', $user->id)->first();
        if ($existing && in_array($existing->status, ['awaiting_signoff', 'certified'], true)) {
            return back()->with('success', $existing->status === 'certified' ? 'You are already certified for this track.' : 'Your request is already with a leader.');
        }

        AcademyCertification::query()->updateOrCreate(
            ['academy_track_id' => $track->id, 'user_id' => $user->id],
            ['status' => 'awaiting_signoff', 'requested_at' => now(), 'signed_off_by' => null, 'signed_off_at' => null, 'notes' => null],
        );

        return back()->with('success', 'Well done! A leader will review your work and sign off your certificate.');
    }

    /** Printable certificate, or a PDF with ?download=1. Only the certified member can open it. */
    public function certificate(Request $request, AcademyCertification $certification): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless($certification->user_id === $request->user()->id && $certification->status === 'certified', 404);
        $certification->load(['user', 'signer', 'track.courses']);

        $renderer = app(\App\Services\Certificates\CertificateRenderer::class);
        $data = $renderer->leadership($certification);
        $data['actions'] = [
            ['label' => 'Download PDF', 'url' => route('youth.academy.certificate', [$certification, 'download' => 1])],
            ['label' => 'My certificates', 'url' => route('youth.certificates'), 'secondary' => true],
        ];

        return $renderer->respond($data, $request->boolean('download'), (string) $certification->certificate_number);
    }

    public function mentoring(Request $request): View
    {
        $user = $request->user();

        $asMentor = Mentorship::query()
            ->where('mentor_id', $user->id)
            ->where('status', '!=', 'ended')
            ->with(['mentee', 'track', 'checkins'])
            ->get();

        $asMentee = Mentorship::query()
            ->where('mentee_id', $user->id)
            ->where('status', '!=', 'ended')
            ->with(['mentor', 'track', 'checkins'])
            ->get();

        return view('youth.mentoring', compact('asMentor', 'asMentee'));
    }

    public function logCheckin(Request $request, Mentorship $mentorship): RedirectResponse
    {
        abort_unless($mentorship->mentor_id === $request->user()->id, 403);

        if ($mentorship->status !== 'active') {
            return back()->withErrors(['checkin' => 'Check-ins can only be logged for an active mentorship.']);
        }

        $data = $request->validate([
            'met_on' => ['required', 'date', 'before_or_equal:today'],
            'mode' => ['required', Rule::in(array_keys(MentorshipCheckin::MODES))],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $mentorship->checkins()->create($data + ['logged_by' => $request->user()->id]);

        return back()->with('success', 'Check-in logged.');
    }
}

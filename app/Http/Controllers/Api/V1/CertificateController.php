<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CourseCertificate;
use App\Models\EventCertificate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

/**
 * The member's own certificates for the app. Without ?include=events the list holds course
 * certificates only, exactly as before, so app versions that only know courses keep working.
 */
class CertificateController extends Controller
{
    /** How long a link to view or download a certificate in the browser stays valid. */
    private const LINK_MINUTES = 15;

    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $courses = CourseCertificate::query()->with('course:id,title')->where('user_id', $userId)->latest('issued_at');

        if (! in_array('events', explode(',', (string) $request->query('include', '')), true)) {
            return response()->json($courses->paginate(20));
        }

        $rows = $courses->limit(200)->get()->map(fn (CourseCertificate $c) => $this->courseRow($c));
        if (Schema::hasTable('event_certificates')) {
            $rows = $rows->concat(EventCertificate::query()
                ->with('event:id,title,starts_at,ends_at,venue')
                ->where('user_id', $userId)
                ->latest('issued_at')
                ->limit(200)
                ->get()
                ->map(fn (EventCertificate $c) => $this->eventRow($c)));
        }

        return response()->json(['data' => $rows->sortByDesc('issued_at')->values()]);
    }

    public function show(Request $request, CourseCertificate $certificate): JsonResponse
    {
        abort_unless($certificate->user_id === $request->user()->id, 403);

        return response()->json($certificate->load('course:id,title'));
    }

    public function showEvent(Request $request, EventCertificate $certificate): JsonResponse
    {
        abort_unless((int) $certificate->user_id === (int) $request->user()->id, 404);

        return response()->json(['data' => $this->eventRow($certificate->load('event:id,title,starts_at,ends_at,venue'))]);
    }

    /** Short-lived links that open the certificate in the browser, to view, print or save as PDF. */
    public function links(Request $request, string $kind, int $id): JsonResponse
    {
        $certificate = match ($kind) {
            'course' => CourseCertificate::query()->findOrFail($id),
            'event' => EventCertificate::query()->findOrFail($id),
            default => abort(404),
        };
        abort_unless((int) $certificate->user_id === (int) $request->user()->id, 404);

        $expires = now()->addMinutes(self::LINK_MINUTES);

        return response()->json(['data' => [
            'view_url' => URL::temporarySignedRoute('certificates.shared', $expires, ['kind' => $kind, 'id' => $id]),
            'pdf_url' => URL::temporarySignedRoute('certificates.shared', $expires, ['kind' => $kind, 'id' => $id, 'download' => 1]),
            'expires_at' => $expires->toIso8601String(),
        ]]);
    }

    /** @return array<string, mixed> */
    private function courseRow(CourseCertificate $certificate): array
    {
        return [
            'kind' => 'course',
            'id' => $certificate->id,
            'title' => $certificate->course?->title ?? 'Course certificate',
            'label' => 'Certificate of completion',
            'certificate_number' => $certificate->certificate_number,
            'issued_at' => ($certificate->issued_at ?? $certificate->created_at)?->toIso8601String(),
            'details' => null,
            'course' => $certificate->course ? ['id' => $certificate->course->id, 'title' => $certificate->course->title] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function eventRow(EventCertificate $certificate): array
    {
        $event = $certificate->event;
        $when = $event?->starts_at;
        $range = $when?->format('j M Y');
        if ($when && $event->ends_at && ! $event->ends_at->isSameDay($when)) {
            $range .= ' to '.$event->ends_at->format('j M Y');
        }

        return [
            'kind' => 'event',
            'id' => $certificate->id,
            'title' => $event?->title ?? 'Event certificate',
            'label' => 'Certificate of attendance',
            'certificate_number' => $certificate->certificate_number,
            'issued_at' => ($certificate->issued_at ?? $certificate->created_at)?->toIso8601String(),
            'details' => collect([$range, $event?->venue])->filter()->implode(' · ') ?: null,
            'event' => $event ? ['id' => $event->id, 'title' => $event->title] : null,
        ];
    }
}

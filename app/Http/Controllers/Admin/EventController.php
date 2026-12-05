<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventCertificate;
use App\Models\EventRegistration;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\EventCertificateService;
use App\Services\Access\HierarchyScopeService;
use App\Services\Notifications\PlatformUpdateNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class EventController extends Controller
{
    public function __construct(
        private HierarchyScopeService $scope,
        private PlatformUpdateNotificationService $updates,
    ) {}

    public function index(Request $request): View
    {
        $base = Event::query();
        $this->scope->scopeQuery($base, $request->user());

        $query = (clone $base)
            ->with([...(\Illuminate\Support\Facades\Schema::hasTable('event_media') ? ['media'] : []), 'organisationUnit', 'registrations' => fn ($q) => $q->with(array_merge(['user:id,name'], \Illuminate\Support\Facades\Schema::hasTable('event_certificates') ? ['certificate:id,event_registration_id,certificate_number'] : []))->latest()])
            ->withCount([
                'registrations',
                'registrations as attended_count' => fn ($q) => $q->where('attendance_status', 'attended'),
                'registrations as absent_count' => fn ($q) => $q->where('attendance_status', 'absent'),
            ]);

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('venue', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('speaker', 'like', "%{$search}%");
            });
        }

        if (in_array($status, ['draft', 'published', 'cancelled', 'completed'], true)) {
            $query->where('status', $status);
        }

        $statusCounts = (clone $base)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.events.index', [
            'events' => $query->orderByDesc('starts_at')->paginate(12)->withQueryString(),
            'stats' => [
                'total' => (clone $base)->count(),
                'published' => (clone $base)->where('status', 'published')->count(),
                'upcoming' => (clone $base)->where('starts_at', '>=', now())->whereNotIn('status', ['cancelled', 'completed'])->count(),
                'completed' => (clone $base)->where('status', 'completed')->count(),
            ],
            'statusCounts' => $statusCounts,
            'filters' => ['q' => $search, 'status' => $status],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        unset($data['poster'], $data['remove_poster'], $data['poster_path']);
        if ($request->hasFile('poster')) {
            $data['poster_path'] = $this->storePoster($request);
        }

        $data['created_by'] = $request->user()->id;
        try {
            $event = Event::create($data);
        } catch (\Throwable $exception) {
            if (! empty($data['poster_path'])) {
                $this->cleanupPoster($data['poster_path'], null);
            }
            throw $exception;
        }

        if ($event->status === 'published') {
            $this->updates->notifyYouth(
                'New event: '.$event->title,
                'A new youth event has been published. Open the event to see the date, venue and registration details.',
                route('public.events.show', $event),
                $event->organisation_unit_id,
                $event->target_age_categories,
                $request->user()->id,
                'events',
            );
        }

        return back()->with('success', 'Event created successfully.');
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $this->authoriseUnit($request, $event->organisation_unit_id);
        $data = $this->validated($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        unset($data['poster'], $data['remove_poster'], $data['poster_path']);
        $oldPoster = $event->poster_path;
        $newPoster = null;
        if ($request->hasFile('poster')) {
            $newPoster = $this->storePoster($request);
            $data['poster_path'] = $newPoster;
        } elseif ($request->boolean('remove_poster')) {
            $data['poster_path'] = null;
        }

        $wasPublished = $event->status === 'published';
        try {
            $event->update($data);
        } catch (\Throwable $exception) {
            if ($newPoster !== null) {
                $this->cleanupPoster($newPoster, $event->id);
            }
            throw $exception;
        }
        if (($newPoster !== null || $request->boolean('remove_poster')) && $oldPoster) {
            $this->cleanupPoster($oldPoster, $event->id);
        }

        if ($event->status === 'published') {
            $this->updates->notifyYouth(
                $wasPublished ? 'Event updated: '.$event->title : 'New event: '.$event->title,
                $wasPublished
                    ? 'Event information has been updated. Open the event to review the latest details.'
                    : 'A new youth event has been published. Open the event to see the latest details.',
                route('public.events.show', $event),
                $event->organisation_unit_id,
                $event->target_age_categories,
                $request->user()->id,
                'events',
            );
        }

        return back()->with('success', 'Event updated successfully.');
    }

    public function updateAttendance(Request $request, Event $event, EventRegistration $registration): RedirectResponse
    {
        abort_unless((int) $registration->event_id === (int) $event->id, 404);
        $this->authoriseUnit($request, $event->organisation_unit_id);

        $data = $request->validate([
            'attendance_status' => 'required|in:registered,attended,absent',
        ]);

        $registration->update([
            'attendance_status' => $data['attendance_status'],
            'attended_at' => $data['attendance_status'] === 'attended' ? now() : null,
        ]);

        return back()->with('success', 'Attendance updated successfully.');
    }

    /** Certificates of attendance for everyone marked as attended who has none yet. */
    public function issueCertificates(Request $request, Event $event, EventCertificateService $certificates): RedirectResponse
    {
        $this->authoriseUnit($request, $event->organisation_unit_id);

        $issued = $certificates->issueForEvent($event, $request->user());

        return back()->with(
            'success',
            $issued > 0
                ? sprintf('%d %s issued. Members with an account see %s under My Certificates.', $issued, Str::plural('certificate', $issued), $issued === 1 ? 'it' : 'them')
                : 'Everyone marked as attended already has a certificate. Mark attendance first to issue more.'
        );
    }

    /** Print or download one attendee's certificate (e.g. for guests without an account). */
    public function certificate(Request $request, Event $event, EventCertificate $certificate, CertificateRenderer $renderer): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless((int) $certificate->event_id === (int) $event->id, 404);
        $this->authoriseUnit($request, $event->organisation_unit_id);

        $data = $renderer->event($certificate);
        $data['actions'] = [
            ['label' => 'Download PDF', 'url' => route('admin.events.certificates.show', [$event, $certificate, 'download' => 1])],
            ['label' => 'Back to events', 'url' => route('admin.events.index'), 'secondary' => true],
        ];

        return $renderer->respond($data, $request->boolean('download'), $certificate->certificate_number);
    }

    public function destroy(Request $request, Event $event): RedirectResponse
    {
        $this->authoriseUnit($request, $event->organisation_unit_id);

        $title = $event->title;
        $unitId = $event->organisation_unit_id;
        $ages = $event->target_age_categories;
        $wasPublished = $event->status === 'published';
        $posterPath = $event->poster_path;
        $event->delete();

        if ($posterPath) {
            $this->cleanupPoster($posterPath, $event->id);
        }

        if ($wasPublished) {
            $this->updates->notifyYouth(
                'Event removed: '.$title,
                'This event has been removed from the Church of Uganda Youth Platform.',
                null,
                $unitId,
                $ages,
                $request->user()->id,
                'events',
            );
        }

        return back()->with('success', 'Event deleted.');
    }

    private function authoriseUnit(Request $request, mixed $unitId): void
    {
        $normalised = $unitId === null || $unitId === '' ? null : (int) $unitId;
        if (! $this->scope->canManage($request->user(), $normalised)) {
            abort(403);
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'organisation_unit_id' => 'nullable|exists:organisation_units,id',
            'title' => 'required|string|max:200',
            'category' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'starts_at' => 'required|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'venue' => 'nullable|string|max:200',
            'directions' => 'nullable|string|max:5000',
            'contact_name' => 'nullable|string|max:160',
            'contact_phone' => 'nullable|string|max:40',
            'contact_email' => 'nullable|email|max:254',
            'theme' => 'nullable|string|max:200',
            'speaker' => 'nullable|string|max:160',
            'organizer' => 'nullable|string|max:160',
            'target_age_categories' => 'nullable|array',
            'target_age_categories.*' => 'in:teen,youth,young_adult',
            'registration_required' => 'boolean',
            'allow_external_registration' => 'boolean',
            'external_registration_url' => 'nullable|url:http,https|max:500',
            'fee' => 'nullable|numeric|min:0',
            'currency' => 'required|string|size:3',
            'capacity' => 'nullable|integer|min:1',
            'registration_deadline' => 'nullable|date',
            'status' => 'required|in:draft,published,cancelled,completed',
            'poster' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:min_width=320,min_height=180,max_width=6000,max_height=4000',
            'remove_poster' => 'sometimes|boolean',
        ]);
    }

    private function storePoster(Request $request): string
    {
        $file = $request->file('poster');
        $mimeExtensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $mimeType = $file->getMimeType();
        if (! is_string($mimeType) || ! isset($mimeExtensions[$mimeType])) {
            throw new \RuntimeException('Uploaded poster has an unsupported detected image type.');
        }
        $extension = $mimeExtensions[$mimeType];

        $disk = Storage::disk('public');
        $disk->makeDirectory('events/posters');

        $sourcePath = $file->getRealPath();
        $expectedSize = $file->getSize();
        if (! is_int($expectedSize) || $expectedSize < 0) {
            throw new \RuntimeException('Unable to determine uploaded event poster size.');
        }

        $source = is_string($sourcePath) ? @fopen($sourcePath, 'rb') : false;
        if ($source === false) {
            throw new \RuntimeException('Unable to read uploaded event poster.');
        }

        try {
            // The UUID existence check alone is subject to a race. The configured
            // public disk is local, so fopen('x') provides atomic no-overwrite creation.
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $path = 'events/posters/'.Str::uuid().'.'.$extension;
                $target = @fopen($disk->path($path), 'x');
                if ($target === false) {
                    continue;
                }

                try {
                    $closeSucceeded = false;
                    try {
                        $copiedBytes = stream_copy_to_stream($source, $target);
                        if ($copiedBytes === false || $copiedBytes !== $expectedSize) {
                            throw new \RuntimeException('Unable to store event poster.');
                        }
                    } finally {
                        if (is_resource($target)) {
                            $closeSucceeded = fclose($target);
                        }
                    }

                    if (! $closeSucceeded) {
                        throw new \RuntimeException('Unable to close stored event poster.');
                    }
                } catch (\Throwable $exception) {
                    $this->cleanupPoster($path, null);
                    throw $exception;
                }

                return $path;
            }

            throw new \RuntimeException('Unable to allocate a unique event poster path.');
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
        }
    }

    private function cleanupPoster(string $path, mixed $eventId): void
    {
        try {
            // Safe to delete only unreferenced paths: this controller is the sole
            // Event mutator; poster_path input is discarded and writes use UUIDs.
            // Updates can assign only their new upload or null, so no supported
            // operation can assign an arbitrary/existing path during this check.
            // Fail closed: if reference status cannot be established, retain the file.
            if (Event::query()->where('poster_path', $path)->exists()) {
                return;
            }

            if (! Storage::disk('public')->delete($path)) {
                $this->logPosterCleanupWarning($path, $eventId);
            }
        } catch (\Throwable $exception) {
            $this->logPosterCleanupWarning($path, $eventId, $exception);
        }
    }

    private function logPosterCleanupWarning(string $path, mixed $eventId, ?\Throwable $exception = null): void
    {
        try {
            $context = ['path' => $path, 'event_id' => $eventId];
            if ($exception !== null) {
                $context['exception'] = $exception;
            }
            Log::warning('Unable to safely clean up event poster.', $context);
        } catch (\Throwable) {
            // Logging must not turn best-effort cleanup into a failed committed operation.
        }
    }
}

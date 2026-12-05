<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventMedia;
use App\Models\EventRegistration;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * What a participant sees around an event: their ticket (with the QR staff scan at the door)
 * and, once they have attended, the event's photos and videos to view and download.
 *
 * Links in emails/SMS are signed, so they work without an account; signed-in members reach the
 * same pages for their own registrations, and event staff can always open them.
 */
final class EventParticipantController extends Controller
{
    public function __construct(private HierarchyScopeService $scope) {}

    public function ticket(Request $request, EventRegistration $registration): View
    {
        $isOwner = $request->user() && (int) $registration->user_id === (int) $request->user()->id;
        abort_unless($isOwner || $request->hasValidSignature() || $this->isStaff($request, $registration->event), 403);

        $registration->loadMissing('event');

        return view('events.ticket', [
            'registration' => $registration,
            'event' => $registration->event,
            'hasMedia' => $registration->hasAttended() && $registration->event->media()->exists(),
            'galleryUrl' => $isOwner ? route('events.gallery', $registration->event) : $registration->galleryUrl(),
        ]);
    }

    public function gallery(Request $request, Event $event): View
    {
        $this->authoriseGallery($request, $event);

        return view('events.gallery', [
            'event' => $event,
            'media' => $event->media()->get(),
        ]);
    }

    /** One photo or video, shown in the page or downloaded (?download=1). */
    public function media(Request $request, Event $event, EventMedia $media): BinaryFileResponse
    {
        abort_unless((int) $media->event_id === (int) $event->id, 404);
        $this->authoriseGallery($request, $event);

        $disk = Storage::disk(EventMedia::DISK);
        abort_unless($disk->exists($media->path), 404);

        $index = $event->media()->where('id', '<=', $media->id)->count();
        $response = response()->file($disk->path($media->path), [
            'Content-Type' => $media->mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
        ]);

        return $request->boolean('download')
            ? $response->setContentDisposition('attachment', $media->downloadName($index))
            : $response;
    }

    /** Everything as one zip file. */
    public function downloadAll(Request $request, Event $event): StreamedResponse
    {
        $this->authoriseGallery($request, $event);

        $items = $event->media()->get();
        abort_if($items->isEmpty(), 404);

        $disk = Storage::disk(EventMedia::DISK);
        $zipPath = tempnam(sys_get_temp_dir(), 'event-media-');
        $zip = new ZipArchive;
        abort_unless($zip->open($zipPath, ZipArchive::OVERWRITE) === true, 500);
        foreach ($items->values() as $i => $item) {
            if ($disk->exists($item->path)) {
                // Photos and videos are already compressed: store them as they are, quickly.
                $name = $item->downloadName($i + 1);
                $zip->addFile($disk->path($item->path), $name);
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
        }
        $zip->close();

        $filename = \Illuminate\Support\Str::slug($event->title).'-photos.zip';

        return response()->streamDownload(function () use ($zipPath): void {
            readfile($zipPath);
            @unlink($zipPath);
        }, $filename, ['Content-Type' => 'application/zip']);
    }

    /**
     * Attendees and event staff only. A valid signed link (from the thank-you message) grants
     * access for the rest of the browser session, so the photo and download links on the page work.
     */
    private function authoriseGallery(Request $request, Event $event): void
    {
        $sessionKey = 'event_gallery_access.'.$event->id;

        if ($request->hasValidSignature() && $request->filled('registration')) {
            $granted = EventRegistration::query()
                ->whereKey((int) $request->query('registration'))
                ->where('event_id', $event->id)
                ->where('attendance_status', 'attended')
                ->exists();
            if ($granted) {
                $request->session()->put($sessionKey, true);

                return;
            }
        }

        if ($request->session()->get($sessionKey) === true || $this->isStaff($request, $event)) {
            return;
        }

        $user = $request->user();
        $attended = $user && EventRegistration::query()
            ->where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->where('attendance_status', 'attended')
            ->exists();

        abort_unless($attended, 403, 'Photos and videos from this event are only available to people who attended.');
    }

    private function isStaff(Request $request, ?Event $event): bool
    {
        $user = $request->user();

        return $user && $event && $user->hasCmsAccess() && $this->scope->canManage($user, $event->organisation_unit_id);
    }
}

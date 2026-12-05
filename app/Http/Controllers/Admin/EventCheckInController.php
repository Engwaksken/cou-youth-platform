<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendEventMessage;
use App\Models\Event;
use App\Models\EventMedia;
use App\Models\EventRegistration;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Event-day tools for staff: checking people in at the door by ticket (QR scan or typed code),
 * the event's photo and video gallery, and the thank-you message to everyone who attended.
 */
final class EventCheckInController extends Controller
{
    public function __construct(private HierarchyScopeService $scope) {}

    /** The check-in desk: scan with the camera or type a ticket code; live counts and recent check-ins. */
    public function desk(Request $request, Event $event): View
    {
        $this->authoriseEvent($request, $event);

        return view('admin.events.check-in', [
            'event' => $event,
            'registered' => $event->registrations()->count(),
            'checkedIn' => $event->registrations()->where('attendance_status', 'attended')->count(),
            'recent' => $event->registrations()->where('attendance_status', 'attended')->latest('attended_at')->limit(12)->get(),
        ]);
    }

    /** Typed (or camera-scanned) code at the desk: check the person in straight away. */
    public function lookup(Request $request, Event $event): RedirectResponse
    {
        $this->authoriseEvent($request, $event);
        $data = $request->validate(['code' => 'required|string|max:300']);

        $code = $this->codeFrom($data['code']);
        $registration = EventRegistration::query()->where('event_id', $event->id)->where('ticket_code', $code)->first();

        if (! $registration) {
            $elsewhere = EventRegistration::query()->with('event:id,title')->where('ticket_code', $code)->first();

            return back()->with('checkin_error', $elsewhere
                ? "That ticket is for a different event: {$elsewhere->event?->title}."
                : 'No ticket with that code. Check the code and try again.');
        }

        return back()->with($this->checkIn($request, $registration));
    }

    /** Where a ticket QR leads when scanned with any phone camera: shows the ticket and a Check in button. */
    public function ticket(Request $request, string $code): View
    {
        $registration = EventRegistration::query()->with(['event', 'user'])->where('ticket_code', $this->codeFrom($code))->firstOrFail();
        $this->authoriseEvent($request, $registration->event);

        return view('admin.events.check-in-ticket', ['registration' => $registration, 'event' => $registration->event]);
    }

    public function confirm(Request $request, string $code): RedirectResponse
    {
        $registration = EventRegistration::query()->with('event')->where('ticket_code', $this->codeFrom($code))->firstOrFail();
        $this->authoriseEvent($request, $registration->event);

        return redirect()->route('admin.events.check-in.ticket', $registration->ticket_code)->with($this->checkIn($request, $registration));
    }

    public function storeMedia(Request $request, Event $event): RedirectResponse
    {
        $this->authoriseEvent($request, $event);

        $request->validate([
            'files' => 'required|array|max:30',
            'files.*' => 'file|mimes:'.EventMedia::IMAGE_MIMES.','.EventMedia::VIDEO_MIMES.'|max:'.EventMedia::VIDEO_MAX_KB,
            'caption' => 'nullable|string|max:200',
        ], [
            'files.required' => 'Choose at least one photo or video.',
            'files.max' => 'Upload at most 30 files at a time.',
            'files.*.mimes' => 'Photos must be JPG, PNG, WebP or HEIC; videos MP4, WebM or MOV.',
            'files.*.max' => 'Each file can be up to '.intdiv(EventMedia::VIDEO_MAX_KB, 1024).' MB.',
        ]);

        $videoExtensions = explode(',', EventMedia::VIDEO_MIMES);
        $added = 0;
        foreach ($request->file('files', []) as $file) {
            $isVideo = in_array(strtolower($file->getClientOriginalExtension()), $videoExtensions, true)
                || str_starts_with((string) $file->getMimeType(), 'video/');
            if (! $isVideo && $file->getSize() > EventMedia::IMAGE_MAX_KB * 1024) {
                continue; // photos have a smaller limit than videos
            }
            EventMedia::query()->create([
                'event_id' => $event->id,
                'type' => $isVideo ? 'video' : 'image',
                'path' => $file->store('event-media/'.$event->id, EventMedia::DISK),
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'mime' => $file->getMimeType(),
                'size' => (int) $file->getSize(),
                'caption' => $request->input('caption'),
                'uploaded_by' => $request->user()->id,
            ]);
            $added++;
        }

        $skipped = count($request->file('files', [])) - $added;

        return back()->with('success', $added.' '.Str::plural('file', $added).' added to the event gallery.'
            .($skipped ? " {$skipped} ".Str::plural('photo', $skipped).' skipped: photos can be up to '.intdiv(EventMedia::IMAGE_MAX_KB, 1024).' MB.' : ''));
    }

    public function destroyMedia(Request $request, Event $event, EventMedia $media): RedirectResponse
    {
        abort_unless((int) $media->event_id === (int) $event->id, 404);
        $this->authoriseEvent($request, $event);
        $media->delete();

        return back()->with('success', 'Removed from the event gallery.');
    }

    /** Thank everyone who attended and has not been thanked yet, with the gallery link. */
    public function sendThankYou(Request $request, Event $event): RedirectResponse
    {
        $this->authoriseEvent($request, $event);

        $ids = $event->registrations()
            ->where('attendance_status', 'attended')
            ->whereNull('thank_you_sent_at')
            ->pluck('id');

        foreach ($ids as $id) {
            SendEventMessage::dispatch($id, SendEventMessage::THANK_YOU);
        }
        $event->forceFill(['thank_you_sent_at' => now()])->save();

        return back()->with('success', $ids->isEmpty()
            ? 'Everyone who attended has already been thanked.'
            : 'Thank-you messages are being sent to '.$ids->count().' '.Str::plural('attendee', $ids->count()).'.');
    }

    /** @return array<string, string> flash data */
    private function checkIn(Request $request, EventRegistration $registration): array
    {
        if ($registration->status === 'cancelled') {
            return ['checkin_error' => "{$registration->name}'s registration was cancelled."];
        }

        if ($registration->hasAttended()) {
            return ['checkin_warning' => "{$registration->name} is already checked in (at {$registration->attended_at?->format('g:i A')})."];
        }

        $registration->update([
            'attendance_status' => 'attended',
            'attended_at' => now(),
            'checked_in_by' => $request->user()->id,
        ]);

        $unpaid = $registration->payment_status === 'pending' ? ' Note: their event fee is still unpaid.' : '';

        return ['checkin_success' => "{$registration->name} is checked in.".$unpaid];
    }

    /** A pasted or scanned value may be the whole QR link; take the ticket code from its end. */
    private function codeFrom(string $value): string
    {
        $value = trim($value);
        if (str_contains($value, '/')) {
            $value = (string) Str::of(parse_url($value, PHP_URL_PATH) ?: $value)->rtrim('/')->afterLast('/');
        }

        return EventRegistration::normaliseTicketCode($value);
    }

    private function authoriseEvent(Request $request, ?Event $event): void
    {
        abort_unless($event && $this->scope->canManage($request->user(), $event->organisation_unit_id), 403);
    }
}

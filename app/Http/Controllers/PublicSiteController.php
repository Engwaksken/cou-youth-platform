<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventRegistrationRequest;
use App\Models\ChurchLocation;
use App\Models\Content;
use App\Models\Course;
use App\Models\DonationCampaign;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\LifeGroup;
use App\Models\PageCard;
use App\Models\PageSlide;
use App\Models\PrayerRequest;
use App\Services\Safeguarding\PrayerSafeguardingScreen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PublicSiteController extends Controller
{
    /** Distance choices for "Churches near me", in km. */
    public const NEAR_DISTANCES_KM = [5, 10, 25, 50, 100];

    public const NEAR_DEFAULT_KM = 25;

    /** @return array{slides: Collection<int, PageSlide>, cards: Collection<int, PageCard>} */
    private function pageContent(string $page): array
    {
        $slides = collect();
        $cards = collect();

        if (Schema::hasTable('page_slides')) {
            $slides = PageSlide::query()->forPage($page)->active()->ordered()->get();
        }

        if (Schema::hasTable('page_cards')) {
            $cards = PageCard::query()->forPage($page)->active()->ordered()->get();
        }

        return compact('slides', 'cards');
    }

    /** Content types shown publicly, with their public labels. */
    public const PUBLIC_CONTENT_TYPES = [
        'news' => 'News',
        'announcement' => 'Announcements',
        'devotion' => 'Devotions',
        'bible_study' => 'Bible study',
        'resource' => 'Resources',
        'opportunity' => 'Opportunities',
        'mission' => 'Missions',
        'talent' => 'Talent',
        'youth_business' => 'Youth businesses',
        'volunteering' => 'Volunteering',
        'community_transformation' => 'Community transformation',
        'advocacy' => 'Advocacy',
        'pastoral_message' => 'Pastoral messages',
        'skills' => 'Skills',
        'entrepreneurship' => 'Entrepreneurship',
        'career' => 'Careers',
        'scholarship' => 'Scholarships',
    ];

    public function news(Request $request): View
    {
        $query = Content::query()->published();
        $type = (string) $request->query('type', '');
        if (array_key_exists($type, self::PUBLIC_CONTENT_TYPES)) {
            $query->where('type', $type);
        } else {
            $type = '';
        }
        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")
                ->orWhere('summary', 'like', "%{$search}%"));
        }

        $availableTypes = Content::query()->published()->distinct()->pluck('type')->all();

        return view('public.news', array_merge(
            [
                'items' => $query->latest('published_at')->paginate(12)->withQueryString(),
                'type' => $type,
                'typeOptions' => array_intersect_key(self::PUBLIC_CONTENT_TYPES, array_flip($availableTypes)),
            ],
            $this->pageContent('news'),
        ));
    }

    public function newsShow(Content $content): View
    {
        abort_unless(Content::query()->published()->whereKey($content->getKey())->exists(), 404);

        $content->loadMissing('organisationUnit');
        $related = Content::query()->published()
            ->whereKeyNot($content->getKey())
            ->where('type', $content->type)
            ->latest('published_at')
            ->limit(3)
            ->get();

        $externalUrl = $content->safeExternalUrl();

        // Approved comments for everyone; a member also sees their own comments still waiting for a moderator.
        $userId = auth()->id();
        $comments = $content->comments()
            ->with('user:id,name')
            ->where(fn ($q) => $q->where('status', 'approved')->when($userId, fn ($q) => $q->orWhere(fn ($q) => $q->where('user_id', $userId)->where('status', 'pending'))))
            ->oldest()
            ->get();

        return view('public.news-show', [
            'content' => $content,
            'related' => $related,
            'externalUrl' => $externalUrl,
            'comments' => $comments,
            'typeLabel' => self::PUBLIC_CONTENT_TYPES[$content->type] ?? ucwords(str_replace('_', ' ', (string) $content->type)),
        ]);
    }

    public function events(Request $request): View
    {
        $query = Event::query()->where('status', 'published')->withCount($this->activeRegistrationsCount());
        if ($request->query('category') === 'mission') {
            $query->where('category', 'mission');
        }
        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")
                ->orWhere('venue', 'like', "%{$search}%"));
        }

        return view('public.events', array_merge(
            [
                'items' => $query->orderBy('starts_at')->paginate(12)->withQueryString(),
                'category' => $request->query('category') === 'mission' ? 'mission' : null,
            ],
            $this->pageContent('events'),
        ));
    }

    public function eventShow(Request $request, Event $event): View
    {
        abort_unless($event->status === 'published', 404);

        $event->loadMissing('organisationUnit')->loadCount($this->activeRegistrationsCount());
        $relatedEvents = Event::query()
            ->where('status', 'published')
            ->whereKeyNot($event->getKey())
            ->when($event->category, fn ($q) => $q->where('category', $event->category))
            ->orderBy('starts_at')
            ->limit(3)
            ->get();

        $existingRegistration = $request->user()
            ? $event->registrations()->where('user_id', $request->user()->id)->first()
            : null;

        return view('public.event-show', compact('event', 'relatedEvents', 'existingRegistration'));
    }

    public function courses(Request $request): View
    {
        $query = Course::query()->where('is_published', true)->with('department:id,name')->withCount('lessons');
        $departments = \App\Models\CourseDepartment::query()->where('is_active', true)->ordered()
            ->whereHas('courses', fn ($q) => $q->where('is_published', true))->get(['id', 'name']);
        $departmentId = $request->integer('department') ?: null;
        if ($departmentId) {
            $query->where('course_department_id', $departmentId);
        }
        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }

        return view('public.courses', array_merge(
            ['items' => $query->latest()->paginate(12)->withQueryString(), 'departments' => $departments, 'departmentId' => $departmentId],
            $this->pageContent('courses'),
        ));
    }

    public function courseShow(Request $request, Course $course): View|RedirectResponse
    {
        abort_unless((bool) $course->is_published, 404);

        // Enrolled youth study inside their portal, where lessons and progress live.
        if ($request->user() && \App\Models\CourseEnrolment::query()
            ->where('course_id', $course->id)
            ->where('user_id', $request->user()->id)
            ->exists()) {
            return redirect()->route('youth.courses.show', $course);
        }

        $course->load(['lessons' => fn ($query) => $query->where('is_published', true), 'department:id,name', 'tutors:id,name']);
        $relatedCourses = Course::query()
            ->where('is_published', true)
            ->whereKeyNot($course->getKey())
            ->latest()
            ->limit(3)
            ->get();

        return view('public.course-show', compact('course', 'relatedCourses'));
    }

    public function lifeGroups(Request $request): View
    {
        $query = LifeGroup::query()
            ->where('is_active', true)
            ->with('organisationUnit')
            ->withCount('members');

        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('meeting_location', 'like', "%{$search}%")
                    ->orWhereHas('organisationUnit', fn ($unit) => $unit->where('name', 'like', "%{$search}%"));
            });
        }

        return view('public.life-groups', array_merge(
            ['items' => $query->orderBy('name')->paginate(12)->withQueryString()],
            $this->pageContent('life-groups'),
        ));
    }

    public function churches(Request $request): View
    {
        $query = ChurchLocation::query()->with('organisationUnit');
        // "Fellowships" in the youth menu: locations whose church unit is a fellowship.
        $unitType = $request->query('type') === 'fellowship' ? 'fellowship' : null;
        if ($unitType) {
            $query->whereHas('organisationUnit', fn ($unit) => $unit->where('type', $unitType));
        }
        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            // The church's name lives on its organisation unit; church_locations has no name column.
            $query->where(fn ($q) => $q->where('address', 'like', "%{$search}%")
                ->orWhereHas('organisationUnit', fn ($unit) => $unit->where('name', 'like', "%{$search}%")));
        }

        // "Near me": the browser sends rounded coordinates (about 1 km), used only for this page and
        // never stored. Only churches with a map location within the chosen distance are listed,
        // nearest first; if none are that close, the nearest ones are shown with a note.
        $near = null;
        $lat = filter_var($request->query('lat'), FILTER_VALIDATE_FLOAT);
        $lng = filter_var($request->query('lng'), FILTER_VALIDATE_FLOAT);
        if ($lat !== false && $lng !== false && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
            $within = (int) $request->query('within', self::NEAR_DEFAULT_KM);
            $within = in_array($within, self::NEAR_DISTANCES_KM, true) ? $within : self::NEAR_DEFAULT_KM;
            $near = ['lat' => round($lat, 2), 'lng' => round($lng, 2), 'within' => $within, 'fallback' => false];
            $scale = cos(deg2rad($near['lat']));
            // Equirectangular distance in degrees squared: accurate enough at church-finding distances.
            $distance = '((latitude - ?) * (latitude - ?)) + (((longitude - ?) * ?) * ((longitude - ?) * ?))';
            $bindings = [$near['lat'], $near['lat'], $near['lng'], $scale, $near['lng'], $scale];

            $near['unmapped'] = (clone $query)->where(fn ($q) => $q->whereNull('latitude')->orWhereNull('longitude'))->count();
            $query->whereNotNull('latitude')->whereNotNull('longitude');
            // The limit is written as a number, not bound: a bound value arrives as text, and SQLite
            // ranks every number below any text, which would let every church through. It comes from
            // the fixed NEAR_DISTANCES_KM list, so it is safe in the SQL.
            $limit = sprintf('%.10F', ($within / 111.32) ** 2);
            $inRange = (clone $query)->whereRaw($distance.' <= '.$limit, $bindings);
            if ($inRange->exists()) {
                $query = $inRange;
            } else {
                $near['fallback'] = true;
            }
            $query->orderByRaw($distance, $bindings);
        } else {
            $query->latest();
        }

        $items = $query->paginate(12)->withQueryString();
        if ($near !== null) {
            $items->getCollection()->each(fn (ChurchLocation $church) => $church->setAttribute(
                'distance_km',
                $this->distanceKm($near['lat'], $near['lng'], (float) $church->latitude, (float) $church->longitude),
            ));
        }

        return view('public.churches', array_merge(
            ['items' => $items, 'near' => $near, 'unitType' => $unitType],
            $this->pageContent('churches'),
        ));
    }

    public function donate(Request $request): View|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('youth.donations');
        }

        $campaigns = DonationCampaign::query()
            ->whereIn('status', ['published', 'active', 'open'])
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->withSum(['donations as amount_raised' => fn ($q) => $q->whereIn('status', ['successful', 'paid', 'completed'])], 'amount')
            ->latest()
            ->paginate(9);

        return view('public.donate', array_merge(
            compact('campaigns'),
            $this->pageContent('donate'),
        ));
    }

    public function prayer(Request $request): View
    {
        $requests = PrayerRequest::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);

        return view('public.prayer', compact('requests'));
    }

    public function storePrayer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            // No page shows public requests yet, so the web form only offers the two
            // pastoral options instead of promising a public prayer wall.
            'visibility' => ['required', Rule::in(['private', 'pastoral_team'])],
        ]);

        $subject = trim($data['subject']);
        $message = trim($data['message']);

        PrayerRequest::query()->create([
            'user_id' => $request->user()->id,
            'organisation_unit_id' => $request->user()->youthProfile?->organisation_unit_id,
            'subject' => $subject,
            'message' => $message,
            'visibility' => $data['visibility'],
            'status' => 'submitted',
            'requires_safeguarding_review' => app(PrayerSafeguardingScreen::class)->requiresReview($subject, $message),
            'assigned_to' => null,
        ]);

        return redirect()->route('public.prayer')->with('success', 'Your prayer request has been submitted securely.');
    }

    public function about(): View
    {
        return view('public.about', $this->pageContent('about'));
    }

    public function registerByToken(Request $request, string $token): View|RedirectResponse|Response
    {
        $event = Event::query()->where('qr_token', $token)->firstOrFail();
        abort_unless($event->status === 'published', 404);

        if ($event->allow_external_registration && $event->external_registration_url) {
            return redirect()->away($this->safeExternalUrl($event->external_registration_url));
        }

        abort_unless($event->registration_required, 404);

        $event->loadCount($this->activeRegistrationsCount());
        $state = $event->registrationState();
        $existingRegistration = $request->user()
            ? $event->registrations()->where('user_id', $request->user()->id)->first()
            : null;

        // Closed or full events still render the page so visitors see why they cannot
        // register, with 410 Gone kept as the status code.
        $status = in_array($state, ['closed', 'full'], true) ? 410 : 200;

        return response()->view('public.event-register', compact('event', 'state', 'existingRegistration'), $status);
    }

    public function storeRegistrationByToken(StoreEventRegistrationRequest $request, string $token): RedirectResponse
    {
        $event = Event::query()->where('qr_token', $token)->firstOrFail();
        abort_unless($event->status === 'published', 404);

        if ($event->allow_external_registration && $event->external_registration_url) {
            return redirect()->away($this->safeExternalUrl($event->external_registration_url));
        }

        if (! $event->registration_required) {
            return back()->withErrors(['event' => 'Registration is not required for this event.']);
        }

        $data = $request->validated();
        $userId = $request->user()?->id;

        $registration = DB::transaction(function () use ($event, $data, $userId): EventRegistration {
            $lockedEvent = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if ($lockedEvent->registration_deadline && now()->gt($lockedEvent->registration_deadline)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'event' => 'Registration for this event has closed.',
                ]);
            }

            if ($userId) {
                $existing = EventRegistration::query()
                    ->where('event_id', $lockedEvent->id)
                    ->where('user_id', $userId)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            if ($lockedEvent->capacity) {
                $used = EventRegistration::query()
                    ->where('event_id', $lockedEvent->id)
                    ->whereIn('status', ['registered', 'confirmed', 'attended'])
                    ->count();

                if ($used >= $lockedEvent->capacity) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'event' => 'This event has reached capacity.',
                    ]);
                }
            }

            return EventRegistration::query()->create([
                'event_id' => $lockedEvent->id,
                'user_id' => $userId,
                'name' => trim((string) $data['name']),
                'phone' => isset($data['phone']) ? trim((string) $data['phone']) : null,
                'email' => isset($data['email']) ? strtolower(trim((string) $data['email'])) : null,
                'status' => 'registered',
                'payment_status' => (float) $lockedEvent->fee > 0 ? 'pending' : 'not_required',
            ]);
        });

        $sentTo = array_filter([$registration->email ? 'email' : null, $registration->phone ? 'SMS' : null]);

        return redirect()->to($registration->ticketUrl())->with('success', "You're registered! This is your ticket: show the QR code at the entrance."
            .($sentTo ? ' We have also sent it to you by '.implode(' and ', $sentTo).'.' : ' Take a screenshot or bookmark this page to keep it.'));
    }

    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return round(6371 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
    }

    /** @return array<string, \Closure> */
    private function activeRegistrationsCount(): array
    {
        return ['registrations as active_registrations_count' => fn ($q) => $q->whereIn('status', Event::ACTIVE_REGISTRATION_STATUSES)];
    }

    private function safeExternalUrl(string $url): string
    {
        $url = trim($url);
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            abort(422, 'The external registration link is not valid.');
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $allowedSchemes = app()->environment('production') ? ['https'] : ['http', 'https'];

        if (! in_array($scheme, $allowedSchemes, true)) {
            abort(422, 'The external registration link is not secure.');
        }

        return $url;
    }
}

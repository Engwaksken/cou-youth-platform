<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\MediaAsset;
use App\Services\Messaging\MessageRecipients;
use App\Support\ChurchOfUgandaDioceses;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Youth portal hubs: Volunteering, Community Transformation, Advocacy and Pastoral Messages
 * and the Grow hubs Skills, Entrepreneurship, Careers and Scholarships
 * (published content of one type), Podcasts (media library episodes) and the Youth Directory.
 */
class YouthHubController extends Controller
{
    /** Each content hub: the content type it lists and how the page introduces it. */
    public const HUBS = [
        'volunteering' => [
            'type' => 'volunteering',
            'route' => 'youth.volunteering',
            'kicker' => 'SERVE',
            'title' => 'Volunteer',
            'highlight' => 'with us',
            'icon' => 'fa-hand-holding-heart',
            'intro' => 'Give your time and gifts at church, in camps, outreach and events. Find a role that fits you.',
            'empty' => 'No volunteering roles are posted right now. Tell the team how you would like to help and they will get in touch.',
            'cta' => ['label' => 'Offer to volunteer', 'icon' => 'fa-hand', 'subject' => 'I would like to volunteer'],
        ],
        'community-transformation' => [
            'type' => 'community_transformation',
            'route' => 'youth.community',
            'kicker' => 'SERVE',
            'title' => 'Community',
            'highlight' => 'transformation',
            'icon' => 'fa-seedling',
            'intro' => 'Stories and projects where young people are changing their communities: health, environment, livelihoods and more.',
            'empty' => 'No community projects are posted yet. Running one in your parish? Share it with the team.',
            'cta' => ['label' => 'Share a community project', 'icon' => 'fa-seedling', 'subject' => 'Community project in my area'],
        ],
        'advocacy' => [
            'type' => 'advocacy',
            'route' => 'youth.advocacy',
            'kicker' => 'SERVE',
            'title' => 'Youth',
            'highlight' => 'advocacy',
            'icon' => 'fa-bullhorn',
            'intro' => 'Speaking up on the issues that affect young people, with the voice of the Church of Uganda.',
            'empty' => 'No advocacy campaigns are posted yet. Is there an issue you want the Church to speak up about?',
            'cta' => ['label' => 'Raise an issue', 'icon' => 'fa-bullhorn', 'subject' => 'An issue young people face'],
        ],
        'skills' => [
            'type' => 'skills',
            'route' => 'youth.skills',
            'kicker' => 'GROW',
            'title' => 'Skills',
            'highlight' => 'for life',
            'icon' => 'fa-screwdriver-wrench',
            'intro' => 'Practical and vocational training: tailoring, ICT, agriculture, crafts and more, offered through the Church and its partners.',
            'empty' => 'No skills trainings are posted right now. Tell the team which skill you would like to learn.',
            'cta' => ['label' => 'Ask about a skill', 'icon' => 'fa-screwdriver-wrench', 'subject' => 'A skill I would like to learn'],
        ],
        'entrepreneurship' => [
            'type' => 'entrepreneurship',
            'route' => 'youth.entrepreneurship',
            'kicker' => 'GROW',
            'title' => 'Youth',
            'highlight' => 'entrepreneurship',
            'icon' => 'fa-lightbulb',
            'intro' => 'Start and grow a business with faith and integrity: business training, mentors, savings groups and funding calls.',
            'empty' => 'No entrepreneurship programmes are posted yet. Have a business idea? Share it with the team.',
            'cta' => ['label' => 'Share a business idea', 'icon' => 'fa-lightbulb', 'subject' => 'My business idea'],
        ],
        'careers' => [
            'type' => 'career',
            'route' => 'youth.careers',
            'kicker' => 'GROW',
            'title' => 'Career',
            'highlight' => 'opportunities',
            'icon' => 'fa-briefcase',
            'intro' => 'Jobs, internships and career guidance for young people, shared by churches, schools and partners.',
            'empty' => 'No career opportunities are posted right now. Ask the team for career guidance.',
            'cta' => ['label' => 'Ask for career guidance', 'icon' => 'fa-briefcase', 'subject' => 'Career guidance'],
        ],
        'scholarships' => [
            'type' => 'scholarship',
            'route' => 'youth.scholarships',
            'kicker' => 'GROW',
            'title' => 'Scholarships',
            'highlight' => '& bursaries',
            'icon' => 'fa-award',
            'intro' => 'Scholarships, bursaries and study support for students, with deadlines and how to apply.',
            'empty' => 'No scholarships are open right now. Ask the team to let you know when one opens.',
            'cta' => ['label' => 'Ask about scholarships', 'icon' => 'fa-award', 'subject' => 'Scholarship enquiry'],
        ],
        'pastoral-messages' => [
            'type' => 'pastoral_message',
            'route' => 'youth.pastoral-messages',
            'kicker' => 'NEWS',
            'title' => 'Pastoral',
            'highlight' => 'messages',
            'icon' => 'fa-envelope-open-text',
            'intro' => 'Letters and words of encouragement from bishops, chaplains and youth pastors.',
            'empty' => 'No pastoral messages have been published yet. Please check back soon.',
            'cta' => ['label' => 'Write to the pastoral team', 'icon' => 'fa-pen', 'subject' => 'A note for the pastoral team'],
        ],
    ];

    public function volunteering(Request $request, MessageRecipients $recipients): View
    {
        return $this->hub($request, $recipients, 'volunteering');
    }

    public function community(Request $request, MessageRecipients $recipients): View
    {
        return $this->hub($request, $recipients, 'community-transformation');
    }

    public function advocacy(Request $request, MessageRecipients $recipients): View
    {
        return $this->hub($request, $recipients, 'advocacy');
    }

    public function skills(Request $request, MessageRecipients $recipients): View
    {
        return $this->hub($request, $recipients, 'skills');
    }

    public function entrepreneurship(Request $request, MessageRecipients $recipients): View
    {
        return $this->hub($request, $recipients, 'entrepreneurship');
    }

    public function careers(Request $request, MessageRecipients $recipients): View
    {
        return $this->hub($request, $recipients, 'careers');
    }

    public function scholarships(Request $request, MessageRecipients $recipients): View
    {
        return $this->hub($request, $recipients, 'scholarships');
    }

    public function pastoralMessages(Request $request, MessageRecipients $recipients): View
    {
        return $this->hub($request, $recipients, 'pastoral-messages');
    }

    /** Talent pages: intro copy and the words that match a member's listed talents and skills. */
    public const TALENTS = [
        'music' => [
            'icon' => 'fa-music', 'highlight' => 'Music',
            'intro' => 'Singers, players, songwriters and worship leaders. Share your sound and find people to make music with.',
            'keywords' => ['music', 'sing', 'choir', 'worship', 'guitar', 'piano', 'keyboard', 'drum', 'bass', 'violin', 'trumpet', 'saxophone', 'vocal', 'song', 'rap', 'dj', 'producer'],
        ],
        'sports' => [
            'icon' => 'fa-futbol', 'highlight' => 'Sports',
            'intro' => 'Football, netball, athletics and more. Tournaments, teams and the young people who love to play.',
            'keywords' => ['sport', 'football', 'soccer', 'netball', 'basketball', 'volleyball', 'rugby', 'athletic', 'running', 'tennis', 'swimming', 'chess', 'cricket', 'boxing', 'cycling', 'fitness'],
        ],
        'arts' => [
            'icon' => 'fa-palette', 'highlight' => 'Arts',
            'intro' => 'Drama, dance, poetry, painting and crafts. Creative gifts that tell the story of faith.',
            'keywords' => ['art', 'drawing', 'painting', 'drama', 'acting', 'dance', 'poetry', 'poem', 'spoken word', 'writing', 'craft', 'fashion', 'sculpt', 'theatre', 'comedy'],
        ],
        'media' => [
            'icon' => 'fa-camera', 'highlight' => 'Media',
            'intro' => 'Photography, video, design and sound. The creators who help the Church tell its story online and on stage.',
            'keywords' => ['photo', 'video', 'film', 'editing', 'graphic', 'design', 'media', 'content', 'camera', 'sound', 'audio', 'animation', 'blog', 'social media', 'livestream'],
        ],
        'other' => [
            'icon' => 'fa-star', 'highlight' => 'Talents',
            'intro' => 'Every gift counts: public speaking, cooking, coding, leadership and more. Discover what young people bring.',
            'keywords' => [],
        ],
    ];

    public function talent(Request $request, MessageRecipients $recipients): View
    {
        $area = array_key_exists((string) $request->query('area'), self::TALENTS) ? (string) $request->query('area') : 'music';
        $talent = self::TALENTS[$area];
        $viewer = $request->user()->loadMissing('youthProfile');
        $isTeen = $viewer->youthProfile?->age_category === 'teen';

        $items = Content::query()->published()
            ->where('type', 'talent')
            ->when($area === 'other',
                fn ($q) => $q->where(fn ($b) => $b->whereNull('talent_area')->orWhere('talent_area', 'other')),
                fn ($q) => $q->where('talent_area', $area))
            ->latest('published_at')
            ->paginate(9, ['*'], 'page')
            ->withQueryString();

        // Listed adults whose talents or skills match this area (never shown to under-18s).
        $members = collect();
        if (! $isTeen) {
            $members = $recipients->directoryProfiles($viewer)
                ->with(['user:id,name,profile_photo', 'organisationUnit:id,name', 'diocese:id,name'])
                ->whereHas('user')
                ->when($talent['keywords'] === [],
                    fn ($q) => $q->where(fn ($b) => $b->whereNotNull('talents')->where('talents', '!=', '[]')),
                    fn ($q) => $q->where(function ($b) use ($talent): void {
                        // MySQL compares JSON columns case-sensitively, so "Singing" would
                        // miss "sing". Compare lower-cased text on every database.
                        foreach ($talent['keywords'] as $word) {
                            $like = '%'.mb_strtolower($word).'%';
                            $b->orWhereRaw('LOWER(CAST(talents AS CHAR)) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(CAST(skills AS CHAR)) LIKE ?', [$like]);
                        }
                    }))
                ->latest('updated_at')
                ->limit(12)
                ->get();
        }

        $myTalents = collect($viewer->youthProfile?->talents ?? [])->merge($viewer->youthProfile?->skills ?? [])->filter();

        return view('youth.talent', [
            'area' => $area,
            'talent' => $talent,
            'items' => $items,
            'members' => $members,
            'isTeen' => $isTeen,
            'canMessage' => $recipients->canMessageMembers($viewer),
            'teamAvailable' => $recipients->teamEmail() !== null,
            'hasTalents' => $myTalents->isNotEmpty(),
        ]);
    }

    public function podcasts(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $episodes = Schema::hasTable('media_assets')
            ? MediaAsset::query()->library($search, null, 'podcasts')->whereIn('type', ['audio', 'video'])->latest()->paginate(12)->withQueryString()
            : new LengthAwarePaginator([], 0, 12, 1, ['path' => $request->url()]);

        return view('youth.podcasts', compact('episodes', 'search'));
    }

    public function directory(Request $request, MessageRecipients $recipients): View
    {
        $viewer = $request->user()->loadMissing('youthProfile');
        $isTeen = $viewer->youthProfile?->age_category === 'teen';
        $filters = [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 80),
            'diocese' => ctype_digit((string) $request->query('diocese')) ? (int) $request->query('diocese') : null,
        ];

        $members = new LengthAwarePaginator([], 0, 24, 1, ['path' => $request->url()]);
        if (! $isTeen) {
            $members = $recipients->directoryProfiles($viewer)
                ->with(['user:id,name,profile_photo', 'organisationUnit:id,name', 'diocese:id,name'])
                ->whereHas('user')
                ->when($filters['diocese'], fn ($q, $id) => $q->where('diocese_id', $id))
                ->when($filters['q'] !== '', function ($q) use ($filters): void {
                    $term = '%'.$filters['q'].'%';
                    $q->where(fn ($b) => $b
                        ->whereHas('user', fn ($u) => $u->where('name', 'like', $term))
                        ->orWhere('interests', 'like', $term)
                        ->orWhere('talents', 'like', $term)
                        ->orWhere('skills', 'like', $term)
                        ->orWhere('ministry_interests', 'like', $term)
                        ->orWhere('school_institution', 'like', $term));
                })
                ->latest('updated_at')
                ->paginate(24)
                ->withQueryString();
        }

        return view('youth.directory', [
            'members' => $members,
            'filters' => $filters,
            'isTeen' => $isTeen,
            'isListed' => (bool) ($viewer->youthProfile?->profile_public) && ! $isTeen,
            'canMessage' => $recipients->canMessageMembers($viewer),
            'dioceses' => ChurchOfUgandaDioceses::options(),
        ]);
    }

    private function hub(Request $request, MessageRecipients $recipients, string $key): View
    {
        $hub = self::HUBS[$key];
        $search = trim((string) $request->query('q', ''));

        $items = Content::query()->published()
            ->where('type', $hub['type'])
            ->with('organisationUnit:id,name')
            ->when($search !== '', fn ($q) => $q->where(fn ($b) => $b
                ->where('title', 'like', "%{$search}%")
                ->orWhere('summary', 'like', "%{$search}%")))
            ->latest('published_at')
            ->paginate(9)
            ->withQueryString();

        return view('youth.hub', [
            'hub' => $hub,
            'items' => $items,
            'search' => $search,
            'teamAvailable' => $recipients->teamEmail() !== null,
        ]);
    }
}

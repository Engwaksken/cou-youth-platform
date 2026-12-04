<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Content;
use App\Models\Event;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use App\Services\Social\SocialPublisher;
use App\Services\Social\SocialPublishException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/** COU Youth social media: connect the handles once, then write each post once. */
final class SocialMediaController extends Controller
{
    public function __construct(private readonly SocialPublisher $publisher) {}

    public function index(Request $request): View
    {
        $accounts = SocialAccount::query()->orderBy('sort_order')->orderBy('name')->get();
        $status = (string) $request->query('status', '');

        $posts = SocialPost::query()
            ->with(['targets.account', 'author:id,name'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.social.index', [
            'accounts' => $accounts,
            'publishable' => $accounts->filter(fn (SocialAccount $a) => $a->is_active && $a->canPublish() && $a->hasCredentials())->values(),
            'posts' => $posts,
            'sources' => $this->shareSources(),
            'status' => $status,
            'stats' => [
                'accounts' => $accounts->where('is_active', true)->count(),
                'published' => SocialPost::query()->where('status', 'published')->count(),
                'scheduled' => SocialPost::query()->where('status', 'scheduled')->count(),
                'attention' => SocialPostTarget::query()->whereIn('status', ['failed', 'unknown'])->count(),
            ],
            'credentialFields' => collect(SocialPublisher::DRIVERS)->map(fn ($driver) => $driver::credentialFields())->all(),
        ]);
    }

    public function storePost(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'link_url' => ['nullable', 'url:http,https', 'max:2048'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'account_ids' => ['required', 'array', 'min:1'],
            'account_ids.*' => ['integer', Rule::exists('social_accounts', 'id')->where('is_active', true)->whereIn('platform', SocialAccount::publishingPlatforms())],
            'source' => ['nullable', 'string', 'regex:/^(content|event):\d+$/'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
            'allow_repost' => ['sometimes', 'boolean'],
        ], [
            'account_ids.required' => 'Choose at least one account to post to.',
            'scheduled_at.after' => 'Pick a time in the future, or leave it blank to post now.',
        ]);

        [$sourceType, $sourceId, $sourceLink] = $this->resolveSource($data['source'] ?? null);

        $payload = [
            'body' => $data['body'],
            'link_url' => $data['link_url'] ?? $sourceLink,
            'image_path' => $request->hasFile('image') ? $request->file('image')->store('social', 'public') : null,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'scheduled_at' => ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null,
        ];

        $accounts = SocialAccount::query()->whereIn('id', $data['account_ids'])->get();
        $result = $this->publisher->compose($payload, $accounts, $request->user()?->id, $request->boolean('allow_repost'));
        $skippedNote = $result['skipped'] !== []
            ? ' Skipped (already posted there): '.implode(', ', $result['skipped']).'.'
            : '';

        if (! $result['post']) {
            if ($payload['image_path']) {
                Storage::disk('public')->delete($payload['image_path']);
            }

            return back()->withInput()->withErrors([
                'account_ids' => 'This was already posted to every account you chose, so nothing was sent again.'.($sourceType ? ' Tick "Post again" to share it a second time on purpose.' : ''),
            ]);
        }

        if ($payload['scheduled_at']) {
            return redirect()->route('admin.social.index')
                ->with('success', 'Post scheduled for '.$payload['scheduled_at']->format('j M Y, H:i').'.'.$skippedNote);
        }

        $post = $this->publisher->publish($result['post']);
        $published = $post->targets->where('status', 'published')->count();
        $total = $post->targets->count();

        return redirect()->route('admin.social.index')->with('success', match (true) {
            $published === $total => "Posted to {$total} ".Str::plural('account', $total).'.'.$skippedNote,
            $published > 0 => "Posted to {$published} of {$total} accounts. Check the ones that need attention below.".$skippedNote,
            default => 'The post could not be published. Check the errors below and retry.'.$skippedNote,
        });
    }

    public function retryTarget(SocialPostTarget $target): RedirectResponse
    {
        $target = $this->publisher->retry($target);

        return back()->with('success', $target->status === 'published'
            ? 'Posted to '.$target->account?->name.'.'
            : 'Still not posted to '.$target->account?->name.': '.$target->error);
    }

    public function destroyPost(SocialPost $post): RedirectResponse
    {
        $wasScheduled = $post->status === 'scheduled';
        if ($post->image_path) {
            Storage::disk('public')->delete($post->image_path);
        }
        $post->delete();

        return back()->with('success', $wasScheduled
            ? 'Scheduled post cancelled.'
            : 'Post removed from this list. Anything already published stays on the social accounts.');
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $data = $this->validatedAccount($request);

        SocialAccount::create([
            ...Arr::only($data, ['platform', 'name', 'handle', 'profile_url', 'sort_order']),
            'credentials' => $this->credentials($request, $data['platform']),
            'settings' => $this->settings($request),
            'is_active' => $request->boolean('is_active'),
            'show_in_footer' => $request->boolean('show_in_footer'),
            'created_by' => $request->user()?->id,
        ]);

        return back()->with('success', 'Social media account added.');
    }

    public function updateAccount(Request $request, SocialAccount $account): RedirectResponse
    {
        $data = $this->validatedAccount($request, $account);
        $platformChanged = $data['platform'] !== $account->platform;

        $account->update([
            ...Arr::only($data, ['platform', 'name', 'handle', 'profile_url', 'sort_order']),
            // Keep saved secrets unless new ones are typed; a new platform starts clean.
            'credentials' => $this->credentials($request, $data['platform'], $platformChanged ? [] : (array) ($account->credentials ?? [])),
            'settings' => $this->settings($request, (array) ($account->settings ?? [])),
            'is_active' => $request->boolean('is_active'),
            'show_in_footer' => $request->boolean('show_in_footer'),
            'verified_at' => $platformChanged ? null : $account->verified_at,
        ]);

        return back()->with('success', 'Social media account updated.');
    }

    public function destroyAccount(SocialAccount $account): RedirectResponse
    {
        $account->delete();

        return back()->with('success', 'Account removed. Its posts stay on the platform itself.');
    }

    public function verifyAccount(SocialAccount $account): RedirectResponse
    {
        try {
            $name = $this->publisher->driverFor($account)->verify($account);
            $account->forceFill(['verified_at' => now(), 'last_error' => null])->save();

            return back()->with('success', 'Connected: '.$account->label().' answered as "'.$name.'".');
        } catch (SocialPublishException|\InvalidArgumentException $exception) {
            $account->forceFill(['verified_at' => null, 'last_error' => mb_strimwidth($exception->getMessage(), 0, 1000)])->save();

            return back()->withErrors(['account' => $exception->getMessage()]);
        } catch (ConnectionException) {
            return back()->withErrors(['account' => 'Could not reach '.$account->label().'. Check the server\'s internet connection and try again.']);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['account' => 'Unexpected error while checking the account.']);
        }
    }

    /** @return array<string, mixed> */
    private function validatedAccount(Request $request, ?SocialAccount $account = null): array
    {
        return $request->validate([
            'platform' => ['required', Rule::in(array_keys(SocialAccount::PLATFORMS))],
            'name' => ['required', 'string', 'max:120'],
            'handle' => ['nullable', 'string', 'max:120'],
            'profile_url' => ['nullable', 'url:https', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'credentials' => ['nullable', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:4000'],
            'graph_version' => ['nullable', 'regex:/^v\d{1,2}\.\d$/'],
            'api_version' => ['nullable', 'regex:/^\d{6}$/'],
        ], [
            'graph_version.regex' => 'Graph API version looks like v23.0.',
            'api_version.regex' => 'LinkedIn API version looks like 202611 (year and month).',
        ]) + ['sort_order' => 0];
    }

    /** Only the fields the chosen platform uses; blank fields keep what is saved. */
    private function credentials(Request $request, string $platform, array $existing = []): ?array
    {
        $driver = SocialPublisher::DRIVERS[$platform] ?? null;
        if (! $driver) {
            return null;
        }

        $credentials = Arr::only($existing, array_keys($driver::credentialFields()));
        foreach (array_keys($driver::credentialFields()) as $field) {
            $value = trim((string) $request->input("credentials.{$field}", ''));
            if ($value !== '') {
                $credentials[$field] = $value;
            }
        }

        return $credentials !== [] ? $credentials : null;
    }

    private function settings(Request $request, array $existing = []): array
    {
        foreach (['graph_version', 'api_version'] as $field) {
            if ($request->filled($field)) {
                $existing[$field] = trim((string) $request->input($field));
            } elseif ($request->has($field)) {
                unset($existing[$field]);
            }
        }

        return $existing;
    }

    /** @return array{0: ?string, 1: ?int, 2: ?string} type, id, public link */
    private function resolveSource(?string $source): array
    {
        if (! $source) {
            return [null, null, null];
        }

        [$type, $id] = explode(':', $source);
        $id = (int) $id;

        if ($type === 'content') {
            $content = Content::query()->published()->find($id);

            return $content ? ['content', $content->id, route('public.news.show', $content)] : [null, null, null];
        }

        $event = Event::query()->where('status', 'published')->find($id);

        return $event ? ['event', $event->id, route('public.events.show', $event)] : [null, null, null];
    }

    /** Recent news and upcoming events admins can share, with ready-made text. */
    private function shareSources(): array
    {
        $content = Content::query()->published()->latest('published_at')->limit(15)->get(['id', 'title', 'slug', 'summary', 'type'])
            ->map(fn (Content $c) => [
                'value' => 'content:'.$c->id,
                'label' => $c->title,
                'group' => 'News & resources',
                'text' => trim($c->title."\n\n".Str::limit((string) $c->summary, 220)),
                'link' => route('public.news.show', $c),
            ]);

        $events = Event::query()->where('status', 'published')->where('starts_at', '>=', now()->subDay())->orderBy('starts_at')->limit(15)->get(['id', 'title', 'starts_at', 'venue'])
            ->map(fn (Event $e) => [
                'value' => 'event:'.$e->id,
                'label' => $e->title.' ('.$e->starts_at?->format('j M').')',
                'group' => 'Upcoming events',
                'text' => trim($e->title."\n".$e->starts_at?->format('l j F, g:i A').($e->venue ? ' · '.$e->venue : '')),
                'link' => route('public.events.show', $e),
            ]);

        return $content->concat($events)->values()->all();
    }
}

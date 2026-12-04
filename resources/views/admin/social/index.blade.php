@extends('admin.layout')
@section('title','Social Media | COU Youth CMS')
@section('content')
@php
    $isSuper = auth()->user()?->organisationRoles()->where('role', 'super_admin')->where('is_active', true)->exists();
    $statusBadges = ['published' => 'badge-success', 'partial' => 'badge-warning', 'scheduled' => '', 'publishing' => '', 'failed' => 'badge-danger'];
    $targetBadges = ['published' => 'badge-success', 'failed' => 'badge-danger', 'unknown' => 'badge-warning', 'queued' => '', 'publishing' => ''];
    $targetLabels = ['unknown' => 'Check account', 'queued' => 'Waiting', 'publishing' => 'Sending'];
    $sourceGroups = collect($sources)->groupBy('group');
@endphp

<div class="page-head"><div><h1><i class="fas fa-share-nodes"></i> Social Media</h1><p>Write once and post to every COU Youth account. The same post is never sent twice to the same account.</p></div>
@if($isSuper)<button type="button" class="btn btn-light" data-open-modal="social-account-create"><i class="fas fa-plus"></i> Add account</button>@endif</div>

<div class="grid stats-grid social-stats">
    <div class="card stat-card"><div class="stat-icon"><i class="fas fa-at"></i></div><div><strong>{{ $stats['accounts'] }}</strong><span>Active accounts</span></div></div>
    <div class="card stat-card"><div class="stat-icon"><i class="fas fa-circle-check"></i></div><div><strong>{{ $stats['published'] }}</strong><span>Posts published</span></div></div>
    <div class="card stat-card"><div class="stat-icon"><i class="fas fa-clock"></i></div><div><strong>{{ $stats['scheduled'] }}</strong><span>Scheduled</span></div></div>
    <div class="card stat-card {{ $stats['attention'] ? 'stat-alert' : '' }}"><div class="stat-icon"><i class="fas fa-triangle-exclamation"></i></div><div><strong>{{ $stats['attention'] }}</strong><span>Need attention</span></div></div>
</div>

<div data-tabs>
<div class="tabs">
    <button class="tab active" data-tab-target="social-compose"><i class="fas fa-pen-nib"></i> Compose</button>
    <button class="tab" data-tab-target="social-posts"><i class="fas fa-list"></i> Posts <span class="tab-count">{{ $posts->total() }}</span></button>
    <button class="tab" data-tab-target="social-accounts"><i class="fas fa-at"></i> Accounts <span class="tab-count">{{ $accounts->count() }}</span></button>
</div>

{{-- Compose --}}
<section id="social-compose" class="tab-panel active">
@if($publishable->isEmpty())
    <div class="card social-empty"><i class="fas fa-plug"></i><h2>No accounts ready to post yet</h2><p class="muted">{{ $isSuper ? 'Add a Facebook Page, Instagram, X, LinkedIn or Telegram account with its access keys in the Accounts tab.' : 'Ask a super administrator to connect COU Youth\'s social media accounts.' }}</p></div>
@else
<form method="POST" action="{{ route('admin.social.posts.store') }}" enctype="multipart/form-data" class="social-compose" id="social-compose-form">
    @csrf
    <div class="card social-compose-main">
        @if($sources !== [])
        <label>Share a news story or event <span class="muted">(optional)</span>
            <select name="source" id="social-source">
                <option value="">Write your own post</option>
                @foreach($sourceGroups as $group => $items)
                    <optgroup label="{{ $group }}">
                        @foreach($items as $item)<option value="{{ $item['value'] }}" data-text="{{ $item['text'] }}" data-link="{{ $item['link'] }}" @selected(old('source') === $item['value'])>{{ $item['label'] }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
            <small>Fills in the text and link for you. Each story or event is shared once per account.</small>
        </label>
        @endif

        <label>Post text
            <textarea name="body" id="social-body" rows="7" maxlength="5000" required placeholder="What would you like to share with the COU Youth community?">{{ old('body') }}</textarea>
            <small class="social-counter" id="social-counter" aria-live="polite"></small>
        </label>

        <div class="social-row">
            <label>Link <span class="muted">(optional)</span>
                <input type="url" name="link_url" id="social-link" value="{{ old('link_url') }}" placeholder="https://…">
            </label>
            <label>Picture <span class="muted">(needed for Instagram)</span>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
            </label>
        </div>
    </div>

    <div class="card social-compose-side">
        <fieldset>
            <legend>Post to</legend>
            @foreach($publishable as $account)
                <label class="social-check">
                    <input type="checkbox" name="account_ids[]" value="{{ $account->id }}" data-platform="{{ $account->platform }}" @checked(in_array($account->id, (array) old('account_ids', $publishable->pluck('id')->all())))>
                    <i class="{{ $account->icon() }}" aria-hidden="true"></i>
                    <span><strong>{{ $account->name }}</strong><small>{{ $account->label() }}@if($account->handle) · {{ $account->handle }}@endif</small></span>
                </label>
            @endforeach
        </fieldset>

        <label>Schedule for later <span class="muted">(optional)</span>
            <input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" min="{{ now()->format('Y-m-d\TH:i') }}">
            <small>Leave blank to post now. Times are {{ config('app.timezone') }}.</small>
        </label>

        <label class="social-check social-repost">
            <input type="checkbox" name="allow_repost" value="1" @checked(old('allow_repost'))>
            <span><strong>Post again</strong><small>Share a story or event a second time on purpose. Identical text is still never repeated.</small></span>
        </label>

        <button type="submit" class="btn btn-primary btn-wide"><i class="fas fa-paper-plane"></i> <span id="social-submit-label">Post now</span></button>
    </div>
</form>
@endif
</section>

{{-- Posts --}}
<section id="social-posts" class="tab-panel">
    <form method="GET" action="{{ route('admin.social.index') }}" class="card social-filter">
        <select name="status" aria-label="Filter by status">
            <option value="">All posts</option>
            @foreach(['published' => 'Published', 'partial' => 'Partly published', 'scheduled' => 'Scheduled', 'failed' => 'Failed'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
        <a class="btn btn-light" href="{{ route('admin.social.index') }}#social-posts">Reset</a>
    </form>

    @forelse($posts as $post)
        <article class="card social-post">
            <div class="social-post-head">
                <span class="badge {{ $statusBadges[$post->status] ?? '' }}">{{ ucfirst($post->status === 'partial' ? 'Partly published' : $post->status) }}</span>
                <small class="muted">
                    @if($post->status === 'scheduled') For {{ $post->scheduled_at?->format('j M Y, H:i') }}
                    @else {{ ($post->published_at ?? $post->created_at)->format('j M Y, H:i') }} @endif
                    @if($post->author) · {{ $post->author->name }} @endif
                </small>
                <form method="POST" action="{{ route('admin.social.posts.destroy', $post) }}" class="social-post-remove">@csrf @method('DELETE')
                    <button class="icon-btn" type="submit" title="{{ $post->status === 'scheduled' ? 'Cancel scheduled post' : 'Remove from this list' }}" aria-label="{{ $post->status === 'scheduled' ? 'Cancel scheduled post' : 'Remove from this list' }}"><i class="fas {{ $post->status === 'scheduled' ? 'fa-ban' : 'fa-trash' }}"></i></button>
                </form>
            </div>
            <div class="social-post-body">
                @if($post->image_path)<img src="{{ $post->imageUrl() }}" alt="" loading="lazy">@endif
                <div>
                    <p>{!! nl2br(e(\Illuminate\Support\Str::limit($post->body, 400))) !!}</p>
                    @if($post->link_url)<a href="{{ $post->link_url }}" target="_blank" rel="noopener" class="social-link"><i class="fas fa-link"></i> {{ \Illuminate\Support\Str::limit($post->link_url, 70) }}</a>@endif
                </div>
            </div>
            <ul class="social-targets">
                @foreach($post->targets as $target)
                    <li>
                        <i class="{{ $target->account?->icon() ?? 'fas fa-share-nodes' }}" aria-hidden="true"></i>
                        <strong>{{ $target->account?->name ?? 'Removed account' }}</strong>
                        <span class="badge {{ $targetBadges[$target->status] ?? '' }}">{{ $targetLabels[$target->status] ?? ucfirst($target->status) }}</span>
                        @if($target->external_url)<a href="{{ $target->external_url }}" target="_blank" rel="noopener">View post <i class="fas fa-arrow-up-right-from-square"></i></a>@endif
                        @if(in_array($target->status, ['failed', 'unknown'], true))
                            <form method="POST" action="{{ route('admin.social.posts.retry', $target) }}">@csrf
                                <button class="btn btn-light btn-sm" type="submit" @if($target->status === 'unknown') data-confirm="Only retry if the post is NOT already on {{ $target->account?->name }}. Retry now?" @endif><i class="fas fa-rotate-right"></i> Retry</button>
                            </form>
                        @endif
                        @if($target->error)<small class="social-error">{{ $target->error }}</small>@endif
                    </li>
                @endforeach
            </ul>
        </article>
    @empty
        <div class="card social-empty"><i class="fas fa-paper-plane"></i><h2>No posts yet</h2><p class="muted">Posts you publish or schedule appear here with their status on each account.</p></div>
    @endforelse
    @if($posts->hasPages())<div class="pagination">{{ $posts->links() }}</div>@endif
</section>

{{-- Accounts --}}
<section id="social-accounts" class="tab-panel">
    <div class="card table-card"><div class="table-wrap"><table>
        <thead><tr><th>Account</th><th>Platform</th><th>Posting</th><th>Footer</th><th>Status</th>@if($isSuper)<th>Actions</th>@endif</tr></thead>
        <tbody>
        @forelse($accounts as $account)
            <tr>
                <td><strong><i class="{{ $account->icon() }}" aria-hidden="true"></i> {{ $account->name }}</strong>@if($account->profile_url)<small><a href="{{ $account->profile_url }}" target="_blank" rel="noopener">{{ $account->handle ?: $account->profile_url }}</a></small>@endif</td>
                <td>{{ $account->label() }}</td>
                <td>
                    @if(! $account->canPublish())<span class="badge">Link only</span>
                    @elseif(! $account->hasCredentials())<span class="badge badge-warning">Keys missing</span>
                    @elseif($account->verified_at)<span class="badge badge-success" title="Checked {{ $account->verified_at->diffForHumans() }}">Connected</span>
                    @else<span class="badge">Not checked</span>@endif
                </td>
                <td>{{ $account->show_in_footer ? 'Shown' : 'Hidden' }}</td>
                <td><span class="badge {{ $account->is_active ? 'badge-success' : '' }}">{{ $account->is_active ? 'Active' : 'Off' }}</span>@if($account->last_error)<small class="social-error">{{ \Illuminate\Support\Str::limit($account->last_error, 140) }}</small>@endif</td>
                @if($isSuper)
                <td><div class="actions">
                    @if($account->canPublish() && $account->hasCredentials())
                        <form method="POST" action="{{ route('admin.social.accounts.verify', $account) }}">@csrf<button class="icon-btn" type="submit" title="Check connection" aria-label="Check connection for {{ $account->name }}"><i class="fas fa-plug-circle-check"></i></button></form>
                    @endif
                    <button class="icon-btn" data-open-modal="social-account-edit-{{ $account->id }}" title="Edit" aria-label="Edit {{ $account->name }}"><i class="fas fa-pen"></i></button>
                    <button class="icon-btn" data-open-modal="social-account-delete-{{ $account->id }}" title="Remove" aria-label="Remove {{ $account->name }}"><i class="fas fa-trash"></i></button>
                </div></td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $isSuper ? 6 : 5 }}" class="empty">No social media accounts yet.</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    <div class="card social-help">
        <h3><i class="fas fa-circle-info"></i> Where to get the keys</h3>
        <ul>
            <li><strong>Facebook Page:</strong> a Meta app with <em>pages_manage_posts</em>. Use the Page ID and a long-lived Page access token.</li>
            <li><strong>Instagram:</strong> a professional account linked to the Facebook Page, with <em>instagram_content_publish</em>. Instagram posts need a picture.</li>
            <li><strong>X:</strong> an app with Read and write permission in the X developer portal. Use the API key and secret plus the account's access token and secret.</li>
            <li><strong>LinkedIn Page:</strong> an app with <em>w_organization_social</em>, an access token from a Page admin, and the organization ID.</li>
            <li><strong>Telegram:</strong> create a bot with @BotFather, make it an admin of the channel, then enter the bot token and @channelname.</li>
            <li><strong>YouTube, TikTok, WhatsApp, Threads:</strong> shown as links in the website footer. They have no general posting API.</li>
        </ul>
    </div>
</section>
</div>

@if($isSuper)
<div class="modal" id="social-account-create"><div class="modal-card large"><div class="modal-head"><div><h2><i class="fas fa-plus-circle"></i> Add social media account</h2><p>Keys are encrypted before they are saved.</p></div><button type="button" class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.social.accounts.store') }}">@csrf
    @include('admin.social._account-form', ['account' => null])
</form></div></div>

@foreach($accounts as $account)
<div class="modal" id="social-account-edit-{{ $account->id }}"><div class="modal-card large"><div class="modal-head"><div><h2><i class="fas fa-pen-to-square"></i> Edit {{ $account->name }}</h2><p>Leave key fields blank to keep the saved ones.</p></div><button type="button" class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.social.accounts.update', $account) }}">@csrf @method('PUT')
    @include('admin.social._account-form', ['account' => $account])
</form></div></div>
<div class="modal" id="social-account-delete-{{ $account->id }}"><div class="modal-card small"><div class="modal-head"><h2>Remove account?</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
<p class="danger-copy">Remove <strong>{{ $account->name }}</strong> from the platform? Its saved keys are deleted. Posts already on {{ $account->label() }} stay there.</p>
<form method="POST" action="{{ route('admin.social.accounts.destroy', $account) }}">@csrf @method('DELETE')<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-danger" type="submit"><i class="fas fa-trash"></i> Remove</button></div></form>
</div></div>
@endforeach
@endif

<script>
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-confirm]');
    if (button && !confirm(button.dataset.confirm)) event.preventDefault();
});
(function () {
    const form = document.getElementById('social-compose-form');
    if (!form) return;
    const body = document.getElementById('social-body');
    const link = document.getElementById('social-link');
    const source = document.getElementById('social-source');
    const counter = document.getElementById('social-counter');
    const schedule = form.querySelector('[name="scheduled_at"]');
    const submitLabel = document.getElementById('social-submit-label');

    function count() {
        const length = body.value.length + (link.value ? link.value.length + 2 : 0);
        const xChecked = form.querySelector('[data-platform="x"]:checked');
        const xLength = body.value.length + (link.value ? 25 : 0);
        counter.textContent = length + ' characters' + (xChecked ? (xLength > 280 ? ' · X allows 280, so the text will be shortened there' : ' · ' + (280 - xLength) + ' left for X') : '');
    }
    source?.addEventListener('change', () => {
        const option = source.selectedOptions[0];
        if (option && option.value) {
            if (!body.value.trim() || confirm('Replace the text with the story\'s summary?')) body.value = option.dataset.text || '';
            link.value = option.dataset.link || '';
        }
        count();
    });
    [body, link].forEach(el => el.addEventListener('input', count));
    form.querySelectorAll('[name="account_ids[]"]').forEach(el => el.addEventListener('change', count));
    schedule?.addEventListener('input', () => { submitLabel.textContent = schedule.value ? 'Schedule post' : 'Post now'; });
    count();
})();
</script>
@endsection

@push('styles')<style>
.social-stats .stat-card{border-left:5px solid var(--primary)}.social-stats .stat-alert{border-left-color:#dc2626}
.social-compose{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(260px,1fr);gap:16px;align-items:start}
.social-compose-main,.social-compose-side{display:grid;gap:14px}
.social-compose label{display:flex;flex-direction:column;gap:6px;font-weight:700}
.social-compose small{font-weight:400;color:var(--muted)}
.social-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.social-compose fieldset{border:0;margin:0;padding:0;display:grid;gap:8px}.social-compose legend{font-weight:800;margin-bottom:6px}
.social-check{flex-direction:row!important;align-items:center;gap:10px!important;padding:10px;border:1px solid var(--border);border-radius:10px;cursor:pointer;font-weight:600!important}
.social-check input{width:auto!important;margin:0}.social-check>i{font-size:1.25rem;color:var(--primary);width:22px;text-align:center}
.social-check span{display:flex;flex-direction:column;line-height:1.3}.social-repost{align-items:flex-start!important}
.social-empty{text-align:center;padding:34px}.social-empty>i{font-size:2rem;color:var(--primary)}
.social-filter{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px}.social-filter select{max-width:240px}
.social-post{margin-bottom:12px;display:grid;gap:10px}
.social-post-head{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.social-post-remove{margin-left:auto}
.social-post-body{display:flex;gap:14px;align-items:flex-start}.social-post-body img{width:96px;height:96px;object-fit:cover;border-radius:10px;flex-shrink:0}
.social-post-body p{margin:0 0 6px;overflow-wrap:anywhere}.social-link{font-weight:700;overflow-wrap:anywhere}
.social-targets{list-style:none;margin:0;padding:0;display:grid;gap:6px;border-top:1px solid var(--border);padding-top:10px}
.social-targets li{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.social-targets li>i{color:var(--primary);width:18px;text-align:center}
.social-targets form{margin:0}.social-error{display:block;width:100%;color:#b42318}
.social-help ul{margin:8px 0 0;padding-left:18px;display:grid;gap:6px}.social-help{margin-top:14px}
@media(max-width:900px){.social-compose{grid-template-columns:1fr}.social-row{grid-template-columns:1fr}.social-post-body{flex-direction:column}.social-post-body img{width:100%;height:180px}}
</style>@endpush

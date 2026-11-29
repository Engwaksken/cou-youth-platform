@extends('admin.layout')
@section('title','Feedback')
@section('content')
<div class="page-head">
    <div>
        <h1><i class="fas fa-comment-dots"></i> Feedback</h1>
        <p>Suggestions and problems sent by members. Messages that mention possible harm are flagged and listed first.</p>
    </div>
</div>

<div class="grid stats-grid feedback-stats">
    @foreach([['New',$stats['new'],'fa-inbox'],['Flagged for safeguarding',$stats['flagged'],'fa-shield-halved'],['All feedback',$stats['total'],'fa-comments']] as [$label,$value,$icon])
        <div class="card stat-card"><div class="stat-icon"><i class="fas {{ $icon }}"></i></div><div><strong>{{ number_format((int) $value) }}</strong><span>{{ $label }}</span></div></div>
    @endforeach
</div>

<div class="card">
    <form method="get" class="filters">
        <select name="status"><option value="">All statuses</option>@foreach(\App\Models\FeedbackSubmission::STATUSES as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select>
        <select name="category"><option value="">All categories</option>@foreach(\App\Models\FeedbackSubmission::CATEGORIES as $v => $l)<option value="{{ $v }}" @selected($filters['category'] === $v)>{{ $l }}</option>@endforeach</select>
        <label class="checkbox"><input type="checkbox" name="safeguarding" value="1" @checked($filters['safeguarding'])> Flagged only</label>
        <button class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
        <a class="btn btn-light" href="{{ route('admin.feedback.index') }}">Reset</a>
    </form>
</div>

@forelse($items as $item)
    <article class="card feedback-card {{ $item->requires_safeguarding_review ? 'is-flagged' : '' }}">
        <div class="feedback-head">
            <div>
                @if($item->requires_safeguarding_review)<span class="badge badge-danger"><i class="fas fa-shield-halved"></i> Safeguarding review</span>@endif
                <span class="badge">{{ \App\Models\FeedbackSubmission::CATEGORIES[$item->category] ?? $item->category }}</span>
                <small class="muted">{{ $item->user?->name ?: 'Former member' }} · {{ $item->organisationUnit?->name ?: 'No church unit' }} · {{ $item->created_at->format('d M Y H:i') }}</small>
            </div>
            <span class="badge {{ $item->status === 'closed' ? 'badge-success' : ($item->status === 'new' ? 'badge-warning' : '') }}">{{ \App\Models\FeedbackSubmission::STATUSES[$item->status] ?? $item->status }}</span>
        </div>
        <div class="feedback-body">{!! nl2br(e($item->message)) !!}</div>
        @if($item->page_url)<small class="muted">Page: {{ $item->page_url }}</small>@endif
        <form method="post" action="{{ route('admin.feedback.update', $item) }}" class="review-form">
            @csrf @method('PUT')
            <input name="admin_notes" value="{{ $item->admin_notes }}" maxlength="3000" placeholder="Internal notes">
            <select name="status">@foreach(\App\Models\FeedbackSubmission::STATUSES as $v => $l)<option value="{{ $v }}" @selected($item->status === $v)>{{ $l }}</option>@endforeach</select>
            <button class="btn btn-primary"><i class="fas fa-check"></i> Save</button>
        </form>
    </article>
@empty
    <div class="card empty">No feedback matches your filters.</div>
@endforelse
<div class="pagination">{{ $items->links() }}</div>

<style>
.feedback-stats{grid-template-columns:repeat(3,minmax(0,1fr))}
.feedback-card{margin-top:12px}.feedback-card.is-flagged{border-left:4px solid #b91c1c}.feedback-head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}.feedback-head small{display:block;margin-top:6px}
.feedback-body{margin:12px 0;line-height:1.6;overflow-wrap:anywhere}
.review-form{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}.review-form input{flex:1;min-width:200px;border:1px solid #d0d5dd;border-radius:10px;padding:10px 11px}.review-form select{border:1px solid #d0d5dd;border-radius:10px;padding:10px}
@media(max-width:900px){.feedback-stats{grid-template-columns:1fr}}
</style>
@endsection

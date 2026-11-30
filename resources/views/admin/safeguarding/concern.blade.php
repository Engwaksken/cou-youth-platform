@extends('admin.layout')
@section('title', 'Concern '.$concern->reference)
@section('content')
<div class="page-head"><div><h1><i class="fas fa-shield-heart"></i> Concern {{ $concern->reference }} @if($concern->urgent)<span class="badge badge-danger">Urgent</span>@endif</h1><p>Opening this case was recorded in the activity log.</p></div><a class="btn btn-light" href="{{ route('admin.safeguarding-concerns.index') }}"><i class="fas fa-arrow-left"></i> All concerns</a></div>

<div class="card">
    <div class="detail-grid">
        <div class="detail-item"><span>Type</span><strong>{{ \App\Models\SafeguardingConcern::CATEGORIES[$concern->category] ?? $concern->category }}</strong></div>
        <div class="detail-item"><span>Reported</span><strong>{{ $concern->created_at?->format('d M Y H:i') }}</strong></div>
        <div class="detail-item"><span>Reported by</span><strong>{{ $concern->reporter?->name ?? 'Deleted account' }}</strong></div>
        <div class="detail-item"><span>Reporter contact</span><strong>{{ $concern->contact_ok ? ($concern->reporter?->phone ? '+'.$concern->reporter->phone : $concern->reporter?->email) : 'Asked not to be contacted' }}</strong></div>
        <div class="detail-item"><span>Unit</span><strong>{{ $concern->organisationUnit?->name ?? '—' }}</strong></div>
        <div class="detail-item"><span>Handled by</span><strong>{{ $concern->handler?->name ?? '—' }}</strong></div>
    </div>
    <h3>Who is involved</h3>
    <p style="white-space:pre-wrap">{{ $concern->about }}</p>
    <h3>What happened</h3>
    <p style="white-space:pre-wrap">{{ $concern->description }}</p>
</div>

<form class="card" method="post" action="{{ route('admin.safeguarding-concerns.update', $concern) }}">
    @csrf @method('PUT')
    <h3 style="margin-top:0">Case notes</h3>
    <label>Status
        <select name="status">
            @foreach(['new' => 'New', 'in_review' => 'In review', 'closed' => 'Closed'] as $value => $label)
                <option value="{{ $value }}" @selected($concern->status === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>Officer notes (encrypted)<textarea placeholder="Actions taken, people contacted and next steps" name="officer_notes" rows="6">{{ old('officer_notes', $concern->officer_notes) }}</textarea></label>
    <div class="modal-actions"><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save</button></div>
</form>
@endsection

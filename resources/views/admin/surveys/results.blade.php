@extends('admin.layout')
@section('title','Survey results')
@section('content')
<div class="page-head">
    <div>
        <h1><i class="fas fa-chart-simple"></i> {{ $survey->title }}</h1>
        <p>{{ $responseCount }} {{ \Illuminate\Support\Str::plural('response', $responseCount) }} · {{ $survey->is_anonymous ? 'Anonymous' : 'Named responses' }}</p>
    </div>
    <a class="btn btn-light" href="{{ route('admin.surveys.index') }}"><i class="fas fa-arrow-left"></i> All surveys</a>
</div>

@if($hidden)
    <div class="card empty"><i class="fas fa-user-shield"></i> Results for this anonymous survey appear once at least {{ \App\Models\Survey::ANONYMITY_THRESHOLD }} people have responded, so no one can be identified from their answers.</div>
@elseif($responseCount === 0)
    <div class="card empty">No responses yet.</div>
@else
    @foreach($results as $row)
        @php $q = $row['question']; @endphp
        <section class="card result-card">
            <h2>{{ $loop->iteration }}. {{ $q->prompt }}</h2>
            @if($q->help_text)<p class="muted" style="margin:0 0 2px">{{ $q->help_text }}</p>@endif
            <p class="muted">{{ \App\Models\SurveyQuestion::TYPES[$q->type] ?? $q->type }} · {{ $row['answered'] }} answered</p>
            @if(isset($row['counts']))
                @php $max = max(1, max($row['counts'] ?: [0])); @endphp
                @if(isset($row['average']))<p><strong>Average: {{ $row['average'] ?? '—' }} / 5</strong></p>@endif
                <div class="bars">
                    @foreach($row['counts'] as $label => $count)
                        <div class="bar-row"><span>{{ $label }}</span><div class="bar-track"><span style="width:{{ round($count / $max * 100) }}%"></span></div><strong>{{ $count }}@if($row['answered']) <small>({{ round($count / $row['answered'] * 100) }}%)</small>@endif</strong></div>
                    @endforeach
                </div>
            @else
                <ul class="texts">
                    @forelse($row['texts'] as $text)<li>{{ $text }}</li>@empty<li class="muted">No written answers.</li>@endforelse
                </ul>
            @endif
        </section>
    @endforeach
@endif

<style>
.result-card{margin-bottom:14px}.result-card h2{margin:0 0 4px;font-size:1.05rem}
.bars{display:grid;gap:8px;margin-top:10px}.bar-row{display:grid;grid-template-columns:minmax(100px,220px) 1fr 90px;gap:10px;align-items:center}.bar-row>span{font-size:.85rem;font-weight:700;overflow-wrap:anywhere}
.bar-track{height:12px;background:#f3f4f6;border-radius:99px;overflow:hidden}.bar-track span{display:block;height:100%;background:var(--primary)}
.texts{margin:10px 0 0;padding-left:18px;display:grid;gap:6px}
@media(max-width:600px){.bar-row{grid-template-columns:1fr}}
</style>
@endsection

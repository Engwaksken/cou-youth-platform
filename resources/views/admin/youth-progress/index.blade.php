@extends('admin.layout')
@section('title', 'Youth Progress')
@section('content')
@php
    $ageLabels = ['teen' => 'Teens', 'youth' => 'Youth', 'young_adult' => 'Young adults'];
    $tone = fn (int $pct): string => $pct >= 80 ? 'badge-success' : ($pct >= 40 ? 'badge-warning' : 'badge-danger');
@endphp
<div class="page-head">
    <div>
        <h1><i class="fas fa-chart-line" aria-hidden="true"></i> Youth Progress</h1>
        <p>Follow how young people in your churches are getting on: profile, courses, certificates and recent activity.</p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('admin.youth-progress.export.csv', request()->query()) }}"><i class="fas fa-file-csv" aria-hidden="true"></i> Export CSV</a>
    </div>
</div>

<div class="grid stats-grid yp-stats">
    @foreach([
        ['Youth', $stats['youth'], 'fa-users'],
        ['Taking courses', $stats['enrolled'], 'fa-book-open'],
        ['Finished a course', $stats['completed'], 'fa-graduation-cap'],
        ['Certificates issued', $stats['certificates'], 'fa-award'],
        ['Checked in this week', $stats['active_week'], 'fa-fire'],
    ] as [$label, $value, $icon])
        <div class="card stat-card"><div class="stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></div><div><strong>{{ number_format((int) $value) }}</strong><span>{{ $label }}</span></div></div>
    @endforeach
</div>

<div class="card">
    <form method="GET" class="filters yp-filters">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search by name or email" aria-label="Search by name or email">
        <select name="diocese_id" aria-label="Filter by diocese">
            <option value="">All dioceses</option>
            @foreach($dioceses as $diocese)<option value="{{ $diocese->id }}" @selected($filters['diocese_id'] === $diocese->id)>{{ $diocese->name }}</option>@endforeach
        </select>
        <select name="age" aria-label="Filter by age group">
            <option value="">All age groups</option>
            @foreach($ageLabels as $value => $label)<option value="{{ $value }}" @selected($filters['age'] === $value)>{{ $label }}</option>@endforeach
        </select>
        <select name="learning" aria-label="Filter by course progress">
            <option value="">Any course progress</option>
            @foreach($learningFilters as $value => $label)<option value="{{ $value }}" @selected($filters['learning'] === $value)>{{ $label }}</option>@endforeach
        </select>
        <button class="btn btn-primary"><i class="fas fa-filter" aria-hidden="true"></i> Filter</button>
        <a class="btn btn-light" href="{{ route('admin.youth-progress.index') }}">Reset</a>
    </form>
</div>

<div class="card table-card"><div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Church</th><th>Profile</th><th>Courses</th><th>Avg. progress</th><th>Lessons</th><th>Certificates</th><th>Last active</th><th></th></tr></thead>
    <tbody>
    @forelse($users as $member)
        @php($row = $summaries[$member->id])
        <tr>
            <td><strong>{{ $member->name }}</strong><small>{{ $ageLabels[$member->youthProfile?->age_category] ?? '—' }}</small></td>
            <td>{{ $member->youthProfile?->organisationUnit?->name ?? '—' }}<small>{{ $member->youthProfile?->diocese?->name }}</small></td>
            <td>
                <span class="badge {{ $tone($row['profile']['percent']) }}">{{ $row['profile']['percent'] }}%</span>
                @if($row['profile']['missing'] !== [])<small title="Missing: {{ implode(', ', $row['profile']['missing']) }}">Missing {{ count($row['profile']['missing']) }}: {{ \Illuminate\Support\Str::limit(implode(', ', $row['profile']['missing']), 40) }}</small>@endif
            </td>
            <td>{{ $row['completed'] }}/{{ $row['enrolled'] }} <small>finished</small></td>
            <td>
                @if($row['enrolled'] > 0)
                    <div class="progress yp-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['average'] }}" aria-label="Average course progress"><span style="width:{{ $row['average'] }}%"></span></div>
                    <small>{{ $row['average'] }}%</small>
                @else<span class="muted">—</span>@endif
            </td>
            <td>{{ $row['lessons_done'] }}</td>
            <td>{{ $row['certificates'] }}</td>
            <td>{{ $row['last_activity']?->format('d M Y') ?? 'Never' }}@if($row['last_checkin'])<small>Check-in {{ \Illuminate\Support\Carbon::parse($row['last_checkin'])->format('d M') }}</small>@endif</td>
            <td><a class="btn btn-light" href="{{ route('admin.youth-progress.show', $member) }}">View <i class="fas fa-arrow-right" aria-hidden="true"></i></a></td>
        </tr>
    @empty
        <tr><td colspan="9" class="empty">No youth match these filters.</td></tr>
    @endforelse
    </tbody>
</table></div><div class="pagination">{{ $users->links() }}</div></div>
@endsection

@push('styles')
<style>
    .yp-stats{grid-template-columns:repeat(5,minmax(0,1fr))}
    .yp-filters{grid-template-columns:2fr 1.3fr 1fr 1.3fr auto auto}
    .yp-progress{margin:6px 0 0;min-width:90px}
    @media(max-width:1100px){.yp-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.yp-filters{grid-template-columns:1fr 1fr}}
    @media(max-width:800px){.yp-stats,.yp-filters{grid-template-columns:1fr}}
</style>
@endpush

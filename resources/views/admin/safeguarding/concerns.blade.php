@extends('admin.layout')
@section('title', 'Safeguarding Concerns')
@section('content')
<div class="page-head"><div><h1><i class="fas fa-shield-heart"></i> Safeguarding Concerns</h1><p>Private reports from members. Details are encrypted and only shown after you confirm it is you.</p></div></div>

<div class="grid stats-grid">
    <div class="card stat-card"><div><strong>{{ $stats['urgent_open'] }}</strong><span>Urgent, open</span></div></div>
    <div class="card stat-card"><div><strong>{{ $stats['new'] }}</strong><span>New</span></div></div>
    <div class="card stat-card"><div><strong>{{ $stats['in_review'] }}</strong><span>In review</span></div></div>
</div>

<div class="card">
    <form class="filters" method="get">
        <select name="status">
            @foreach(['open' => 'Open cases', 'new' => 'New', 'in_review' => 'In review', 'closed' => 'Closed', 'all' => 'All'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
    </form>
</div>

<div class="card table-card"><div class="table-wrap"><table>
    <thead><tr><th>Reference</th><th>Type</th><th>Unit</th><th>Status</th><th>Reported</th><th></th></tr></thead>
    <tbody>
    @forelse($concerns as $concern)
        <tr>
            <td><strong>{{ $concern->reference }}</strong>@if($concern->urgent) <span class="badge badge-danger">Urgent</span>@endif</td>
            <td>{{ \App\Models\SafeguardingConcern::CATEGORIES[$concern->category] ?? $concern->category }}</td>
            <td>{{ $concern->organisationUnit?->name ?? '—' }}</td>
            <td><span class="badge {{ $concern->status === 'closed' ? 'badge-success' : 'badge-warning' }}">{{ ucfirst(str_replace('_', ' ', $concern->status)) }}</span></td>
            <td>{{ $concern->created_at?->format('d M Y H:i') }}</td>
            <td><a class="btn btn-light" href="{{ route('admin.safeguarding-concerns.show', $concern) }}"><i class="fas fa-folder-open"></i> Open</a></td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">No concerns here.</td></tr>
    @endforelse
    </tbody>
</table></div><div class="pagination">{{ $concerns->links() }}</div></div>
@endsection

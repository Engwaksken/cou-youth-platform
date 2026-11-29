@extends('admin.layout')
@section('title','Surveys')
@section('content')
<div class="page-head">
    <div>
        <h1><i class="fas fa-square-poll-vertical"></i> Surveys</h1>
        <p>Ask youth for their views. Anonymous results stay hidden until at least {{ \App\Models\Survey::ANONYMITY_THRESHOLD }} people respond.</p>
    </div>
    <button class="btn btn-primary" data-open-modal="survey-create"><i class="fas fa-plus"></i> New Survey</button>
</div>

<div class="card table-card"><div class="table-wrap"><table>
    <thead><tr><th>Survey</th><th>Audience</th><th>Window</th><th>Questions</th><th>Responses</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse($surveys as $survey)
        <tr>
            <td><strong>{{ $survey->title }}</strong><small>{{ $survey->is_anonymous ? 'Anonymous' : 'Named responses' }} · {{ $survey->organisationUnit?->name ?: 'All Church' }}</small></td>
            <td>{{ \App\Models\Survey::AUDIENCES[$survey->audience_age_category] ?? $survey->audience_age_category }}</td>
            <td>{{ $survey->opens_at?->format('d M Y') ?: 'Now' }}<small>to {{ $survey->closes_at?->format('d M Y') ?: 'no end date' }}</small></td>
            <td>{{ $survey->questions->count() }}</td>
            <td>{{ $survey->responses_count }}</td>
            <td><span class="badge {{ $survey->isOpenNow() ? 'badge-success' : ($survey->status === 'closed' ? 'badge-danger' : 'badge-warning') }}">{{ $survey->isOpenNow() ? 'Open now' : (\App\Models\Survey::STATUSES[$survey->status] ?? $survey->status) }}</span></td>
            <td><div class="actions">
                <a class="icon-btn" title="Results" href="{{ route('admin.surveys.results', $survey) }}"><i class="fas fa-chart-simple"></i></a>
                <button class="icon-btn" title="Edit" data-open-modal="survey-edit-{{ $survey->id }}"><i class="fas fa-pen"></i></button>
            </div></td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">No surveys yet.</td></tr>
    @endforelse
    </tbody>
</table></div><div class="pagination">{{ $surveys->links() }}</div></div>

<div id="survey-create" class="modal"><div class="modal-card large"><div class="modal-head"><h2><i class="fas fa-plus"></i> New Survey</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.surveys.store') }}">@csrf @include('admin.surveys._form', ['survey' => null])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save Survey</button></div></form>
</div></div>

@foreach($surveys as $survey)
<div id="survey-edit-{{ $survey->id }}" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Edit {{ $survey->title }}</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.surveys.update', $survey) }}">@csrf @method('PUT') @include('admin.surveys._form', ['survey' => $survey])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Update Survey</button></div></form>
</div></div>
@endforeach

<style>
.q-help{margin:0 0 10px;font-size:.8rem}
.q-rows{display:grid;gap:10px}@media(min-width:960px){.q-rows{grid-template-columns:1fr 1fr}}.q-row{display:grid;grid-template-columns:28px 1fr 150px;gap:8px;padding:10px;border:1px solid #e5e7eb;border-radius:10px}
.q-row input,.q-row select,.q-row textarea{border:1px solid #d0d5dd;border-radius:8px;padding:8px 10px;width:100%}
.q-row textarea,.q-row .q-req{grid-column:2/4}.q-num{font-weight:800;color:var(--primary);padding-top:8px}.q-req{display:flex;gap:6px;align-items:center;font-size:.8rem}.q-req input{width:auto}
.q-locked{padding-left:20px}
@media(max-width:600px){.q-row{grid-template-columns:1fr}.q-row textarea,.q-row .q-req{grid-column:auto}}
</style>
@endsection

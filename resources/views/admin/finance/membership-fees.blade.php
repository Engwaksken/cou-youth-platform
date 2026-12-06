@extends('admin.layout')
@section('title','Membership Fees')
@section('content')
<div class="page-head"><div><h1><i class="fas fa-coins"></i> Membership Fees</h1><p>Configure annual membership fees and record member payments.</p></div><div class="actions"><button class="btn btn-primary" data-open-modal="fee-add"><i class="fas fa-plus"></i> Add fee</button><button class="btn btn-light" data-open-modal="payment-add"><i class="fas fa-receipt"></i> Record payment</button></div></div>
@php($paymentsOpen = $filters->active() || request()->filled('payments_page'))
<div class="grid stats-grid">
    <div class="card stat-card"><span class="stat-icon"><i class="fas fa-tags"></i></span><div><strong>{{ $stats['configured'] }}</strong><span>Configured fees</span></div></div>
    <div class="card stat-card"><span class="stat-icon"><i class="fas fa-money-bill-wave"></i></span><div><strong>{{ number_format($stats['collected']) }}</strong><span>Collected{{ $filters->active() ? ' (filtered)' : '' }}</span></div></div>
    <div class="card stat-card"><span class="stat-icon"><i class="fas fa-receipt"></i></span><div><strong>{{ number_format($stats['payments']) }}</strong><span>Payments</span></div></div>
    <div class="card stat-card"><span class="stat-icon"><i class="fas fa-users"></i></span><div><strong>{{ number_format((int) $stats['members']) }}</strong><span>Members who paid</span></div></div>
</div>
<div data-tabs>
<div class="tabs"><button class="tab {{ $paymentsOpen ? '' : 'active' }}" type="button" data-tab-target="fees-list">Fees</button><button class="tab {{ $paymentsOpen ? 'active' : '' }}" type="button" data-tab-target="payments-list">Payments</button></div>
<section class="tab-panel {{ $paymentsOpen ? '' : 'active' }}" id="fees-list">
    <div class="card"><form class="filters" method="GET">
        <input name="q" placeholder="Search fees" value="{{ request('q') }}"><input type="number" name="year" placeholder="Year" value="{{ request('year') }}">
        @foreach(['diocese_id','church_id','period','from','to'] as $keep)@if(request()->filled($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif @endforeach
        <button class="btn btn-primary">Filter</button><a class="btn btn-light" href="{{ route('admin.membership-fees.index') }}">Reset</a>
    </form></div>
    <div class="card table-card"><div class="table-wrap"><table><thead><tr><th>Name</th><th>Year</th><th>Amount</th><th>Church unit</th><th>Due</th><th>Status</th><th>Actions</th></tr></thead><tbody>@forelse($fees as $f)<tr><td><strong>{{ $f->name }}</strong><small>{{ \Illuminate\Support\Str::limit($f->description,80) }}</small></td><td>{{ $f->year }}</td><td>{{ $f->currency }} {{ number_format((float)$f->amount) }}</td><td>{{ $f->organisation_name ?: 'All units' }}</td><td>{{ $f->due_date ?: '—' }}</td><td><span class="badge {{ $f->is_active ? 'badge-success' : '' }}">{{ $f->is_active ? 'Active' : 'Inactive' }}</span></td><td class="actions"><button class="btn btn-light" data-open-modal="fee-edit-{{ $f->id }}">Edit</button><button class="btn btn-danger" data-open-modal="fee-delete-{{ $f->id }}">Delete</button></td></tr>@empty<tr><td colspan="7" class="empty">No membership fees configured.</td></tr>@endforelse</tbody></table></div><div class="pagination">{{ $fees->links() }}</div></div>
</section>
<section class="tab-panel {{ $paymentsOpen ? 'active' : '' }}" id="payments-list">
    <div class="card"><form class="filters" method="GET" data-church-filter>
        @foreach(['q','year'] as $keep)@if(request()->filled($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif @endforeach
        <label>Diocese<select name="diocese_id" data-diocese-select><option value="">All dioceses</option>@foreach($dioceses as $d)<option value="{{ $d->id }}" @selected($filters->dioceseId === (int) $d->id)>{{ $d->name }}</option>@endforeach</select></label>
        <label>Church<select name="church_id" data-church-select><option value="">All churches</option>@foreach($churches as $c)<option value="{{ $c->id }}" data-diocese="{{ $c->diocese_id }}" @selected($filters->churchId === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
        <label>Period<select name="period">@foreach(\App\Services\Finance\MembershipPaymentFilters::PERIODS as $value => $label)<option value="{{ $value }}" @selected($filters->period === $value)>{{ $label }}</option>@endforeach</select></label>
        @if($filters->period === 'custom')
            <label>From<input type="date" name="from" value="{{ $filters->from?->format('Y-m-d') }}"></label>
            <label>To<input type="date" name="to" value="{{ $filters->to?->format('Y-m-d') }}"></label>
        @endif
        <button class="btn btn-primary">Filter</button><a class="btn btn-light" href="{{ route('admin.membership-fees.index', array_filter(['q' => request('q'), 'year' => request('year')])) }}#payments-list">Reset</a>
    </form>
    <p class="muted" style="margin:10px 0 0">{{ number_format($payments->total()) }} {{ \Illuminate\Support\Str::plural('payment', $payments->total()) }} &middot; {{ number_format($stats['collected']) }} collected &middot; {{ $filters->periodLabel() }}</p></div>
    <div class="card table-card"><div class="table-wrap"><table>
        <thead><tr><th>Date</th><th>Member</th><th>Diocese</th><th>Church</th><th>Fee</th><th>Amount</th><th>Method</th><th>Reference</th></tr></thead>
        <tbody>@forelse($payments as $p)<tr><td>{{ \Illuminate\Support\Carbon::parse($p->paid_at)->format('d M Y H:i') }}</td><td>{{ $p->member_name }}<small>{{ $p->member_reference }}</small></td><td>{{ $p->diocese_name ?: '—' }}</td><td>{{ $p->church_name ?: '—' }}</td><td>{{ $p->fee_name }}</td><td>{{ $p->currency }} {{ number_format((float)$p->amount) }}</td><td>{{ $p->payment_method ?: '—' }}</td><td>{{ $p->reference ?: '—' }}</td></tr>@empty<tr><td colspan="8" class="empty">{{ $filters->active() ? 'No membership payments match these filters.' : 'No membership payments recorded.' }}</td></tr>@endforelse</tbody>
    </table></div><div class="pagination">{{ $payments->fragment('payments-list')->links() }}</div></div>
</section>
</div>
<div class="modal" id="fee-add"><div class="modal-card"><div class="modal-head"><h2>Add Membership Fee</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><form method="POST" action="{{ route('admin.membership-fees.store') }}">@csrf @include('admin.finance._membership-fee-fields',['fee'=>null])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary">Save</button></div></form></div></div>
<div class="modal" id="payment-add"><div class="modal-card"><div class="modal-head"><h2>Record Membership Payment</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><form method="POST" action="{{ route('admin.membership-fees.payments.store') }}" data-church-filter>@csrf<x-admin.form-tabs prefix="payment-new" :tabs="['main' => 'Payment', 'more' => 'Member & reference']"><x-admin.form-tab name="main"><div class="form-grid"><label>Fee<select name="membership_fee_id" required>@foreach($allFees as $f)<option value="{{ $f->id }}">{{ $f->year }} — {{ $f->name }} ({{ $f->currency }} {{ number_format((float)$f->amount) }})</option>@endforeach</select></label><label>Member name<input placeholder="Full name" name="member_name" required></label><label>Amount<input placeholder="e.g. 20000" type="number" step="0.01" min="0.01" name="amount" required></label><label>Currency<input placeholder="UGX" name="currency" value="UGX" maxlength="3" required></label><label>Payment method<select name="payment_method"><option>Cash</option><option>Mobile Money</option><option>Bank</option><option>Card</option><option>Other</option></select></label><label>Paid at<input type="datetime-local" name="paid_at" value="{{ now()->format('Y-m-d\TH:i') }}" required></label></div></x-admin.form-tab><x-admin.form-tab name="more"><div class="form-grid"><label>Diocese<select name="diocese_id" data-diocese-select><option value="">Not specified</option>@foreach($dioceses as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></label><label>Church<select name="organisation_unit_id" data-church-select><option value="">Not specified</option>@foreach($churches as $c)<option value="{{ $c->id }}" data-diocese="{{ $c->diocese_id }}">{{ $c->name }}</option>@endforeach</select></label><label>Member reference<input placeholder="e.g. membership number" name="member_reference"></label><label>Reference<input placeholder="e.g. receipt or transaction number" name="reference"></label></div></x-admin.form-tab></x-admin.form-tabs><div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary">Record payment</button></div></form></div></div>
@foreach($fees as $f)<div class="modal" id="fee-edit-{{ $f->id }}"><div class="modal-card"><div class="modal-head"><h2>Edit Membership Fee</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><form method="POST" action="{{ route('admin.membership-fees.update',$f->id) }}">@csrf @method('PUT') @include('admin.finance._membership-fee-fields',['fee'=>$f])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary">Update</button></div></form></div></div><div class="modal" id="fee-delete-{{ $f->id }}"><div class="modal-card small"><div class="modal-head"><h2>Delete membership fee?</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><p>Deleting <strong>{{ $f->name }}</strong> will also remove its recorded payments.</p><form method="POST" action="{{ route('admin.membership-fees.destroy',$f->id) }}">@csrf @method('DELETE')<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-danger">Delete</button></div></form></div></div>@endforeach
<script>
// Church pickers list only the churches in the chosen diocese; choosing a church fills in its diocese.
document.querySelectorAll('[data-church-filter]').forEach(function (form) {
    var diocese = form.querySelector('[data-diocese-select]');
    var church = form.querySelector('[data-church-select]');
    if (!diocese || !church) return;
    function sync() {
        Array.prototype.forEach.call(church.options, function (option) {
            if (!option.value) return;
            var show = !diocese.value || option.dataset.diocese === diocese.value;
            option.hidden = !show;
            option.disabled = !show;
        });
        if (church.selectedOptions[0] && church.selectedOptions[0].disabled) church.value = '';
    }
    diocese.addEventListener('change', sync);
    church.addEventListener('change', function () {
        var picked = church.selectedOptions[0];
        if (picked && picked.dataset.diocese && !diocese.value) { diocese.value = picked.dataset.diocese; sync(); }
    });
    sync();
});
</script>
@endsection

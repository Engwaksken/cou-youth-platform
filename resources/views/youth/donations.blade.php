@extends('youth.layout')
@section('title', 'Donations & Contributions | COU Youth')
@section('youth_content')
<section class="hero">
    <h1><span class="scribble">Give</span></h1>
    <p>Your giving funds camps, Bible studies, mentorship and outreach for young people across Uganda. Every shilling goes further than you think.</p>
    <button type="button" class="btn btn-primary hero-give" data-dialog-open="giveDialog" aria-haspopup="dialog" aria-controls="giveDialog"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i> Make a gift</button>
</section>

<div class="giving-overview">
    <div class="card giving-stat">
        <span class="help-icon"><i class="fas fa-heart" aria-hidden="true"></i></span>
        <div>
            <small>You've given</small>
            <strong>UGX {{ number_format($stats['successful_ugx'], 0) }}</strong>
            <span class="muted">@if($stats['successful_ugx'] > 0)Thank you for your generosity.@else Big or small, every gift helps a young person grow.@endif</span>
        </div>
    </div>
    <div class="card giving-stat">
        <span class="help-icon"><i class="fas fa-clock" aria-hidden="true"></i></span>
        <div>
            <small>Waiting for payment</small>
            <strong>{{ $stats['pending'] }}</strong>
            <span class="muted">{{ $stats['pending'] ? 'Approve the prompt on your phone to complete.' : 'Nothing waiting right now.' }}</span>
        </div>
    </div>
    <aside class="card giving-help">
        <h2><i class="fas fa-shield-halved" aria-hidden="true"></i> Secure giving</h2>
        <div class="help-points"><span><i class="fas fa-user-shield"></i> Only you can see your giving history</span><span><i class="fas fa-mobile-screen-button"></i> Mobile Money prompts where supported</span><span><i class="fas fa-receipt"></i> References and receipt numbers kept</span></div>
    </aside>
</div>

@if($fees->isNotEmpty())
@php($openFee = old('_form') === 'fee' ? (int) old('membership_fee_id') : ($selectedFee ? (int) $selectedFee : null))
<section class="card fees-card" id="contributions-due">
    <div class="section-head"><span class="help-icon"><i class="fas fa-coins" aria-hidden="true"></i></span><div><span class="section-kicker">MEMBERSHIP</span><h2>Contributions due</h2><p class="muted">Pay your membership contributions online. Your church sees the payment as soon as it goes through.</p></div></div>
    <div class="fee-list">
        @foreach($fees as $fee)
        <div class="fee-row {{ $fee->is_paid ? 'is-paid' : '' }}">
            <div class="fee-main">
                <strong>{{ $fee->name }}, {{ $fee->year }}</strong>
                <small>{{ $fee->organisation_name ?: 'All members' }}@if($fee->due_date) · Due {{ \Illuminate\Support\Carbon::parse($fee->due_date)->format('d M Y') }}@endif</small>
                @if($fee->amount > 0)
                <div class="fee-progress" aria-hidden="true"><span style="width: {{ min(100, round($fee->paid / $fee->amount * 100)) }}%"></span></div>
                <small>{{ $fee->currency }} {{ number_format($fee->paid) }} of {{ number_format($fee->amount) }} paid</small>
                @endif
            </div>
            <div class="fee-side">
                @if($fee->is_paid)
                    <span class="status status-paid"><i class="fas fa-check" aria-hidden="true"></i>&nbsp;Paid</span>
                @else
                    <strong>{{ $fee->currency }} {{ number_format($fee->remaining) }}</strong>
                    @if($fee->is_overdue)<span class="status status-failed">Overdue</span>@else<span class="status status-pending">Due</span>@endif
                    @if($gateways->isNotEmpty())
                    <button type="button" class="btn btn-primary btn-sm" data-pay-fee
                        data-fee-id="{{ $fee->id }}" data-fee-name="{{ $fee->name }}, {{ $fee->year }}"
                        data-fee-currency="{{ $fee->currency }}" data-fee-remaining="{{ (int) ceil($fee->remaining) }}"
                        data-fee-minimum="{{ (int) ceil($fee->minimum) }}" @if($openFee === (int) $fee->id) data-pay-on-load @endif>
                        <i class="fas fa-lock" aria-hidden="true"></i> Pay now</button>
                    @endif
                @endif
            </div>
        </div>
        @endforeach
    </div>
    @if($gateways->isEmpty())
    <div class="empty-note"><i class="fas fa-circle-info"></i><span>Online payment is not switched on yet. Pay through your church for now.</span></div>
    @endif
</section>

@if($gateways->isNotEmpty())
<dialog id="feeDialog" class="y-dialog" aria-labelledby="fee-title">
    <div class="y-dialog-head">
        <div class="section-head"><span class="help-icon"><i class="fas fa-coins" aria-hidden="true"></i></span><div><h2 id="fee-title">Pay contribution</h2><p class="muted" data-fee-label></p></div></div>
        <button type="button" class="y-dialog-close" data-dialog-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="y-dialog-body">
        @if($errors->any() && old('_form') === 'fee')
        <div class="form-errors" role="alert"><strong>Please correct the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('youth.donations.store') }}" class="giving-form">
            @csrf
            <input type="hidden" name="_form" value="fee">
            <input type="hidden" name="membership_fee_id" value="{{ old('membership_fee_id') }}" data-fee-field="id">
            <input type="hidden" name="currency" value="{{ old('currency') }}" data-fee-field="currency">
            <label><span>Amount (<span data-fee-currency-label>UGX</span>)</span>
                <input type="number" name="amount" step="1" value="{{ old('_form') === 'fee' ? old('amount') : '' }}" placeholder="Amount to pay" required data-fee-field="amount">
                <small data-fee-hint></small>
            </label>
            <div class="form-grid">
                <label>Payment method
                    <select name="payment_gateway_id" required data-fee-gateways>
                        <option value="">Select payment method</option>
                        @foreach($gateways as $gateway)
                            <option value="{{ $gateway->id }}" data-currency="{{ strtoupper($gateway->currency) }}" data-provider="{{ $gateway->provider }}" @selected(old('_form') === 'fee' && (string) old('payment_gateway_id') === (string) $gateway->id)>{{ $gateway->name }}, {{ strtoupper($gateway->currency) }}{{ $gateway->is_test_mode ? ' (Test)' : '' }}</option>
                        @endforeach
                    </select>
                    <small data-fee-no-gateway hidden>No payment method takes this currency yet. Pay through your church.</small>
                </label>
                <label>Mobile Money / payment phone
                    <input type="tel" name="donor_phone" value="{{ old('_form') === 'fee' ? old('donor_phone') : '' }}" maxlength="40" placeholder="e.g. 0772 123456">
                    <small>Needed for Mobile Money. Type it any way: 0772 123456, 772123456 or +256 772 123456.</small>
                </label>
            </div>
            @include('youth.partials.manual-payment', ['formName' => 'fee'])
            <div class="y-dialog-actions">
                <button type="button" class="btn btn-ghost" data-dialog-close>Cancel</button>
                <button class="btn btn-primary" type="submit"><i class="fas fa-lock" aria-hidden="true"></i> Pay securely</button>
            </div>
        </form>
    </div>
</dialog>
@endif
@endif

@if($tuitionCourse && $tuition)
@php($tuitionGateways = $gateways->filter(fn ($g) => strtoupper((string) $g->currency) === $tuition['currency'])->values())
<section class="card fees-card" id="course-tuition">
    <div class="section-head"><span class="help-icon"><i class="fas fa-graduation-cap" aria-hidden="true"></i></span><div><span class="section-kicker">COURSE TUITION</span><h2>{{ $tuitionCourse->title }}</h2><p class="muted">Your certificate for this course is issued once the tuition is paid.</p></div></div>
    <div class="fee-list">
        <div class="fee-row {{ $tuition['settled'] ? 'is-paid' : '' }}">
            <div class="fee-main">
                <strong>Tuition: {{ $tuition['label'] }}</strong>
                @if($tuition['paid'] > 0 && ! $tuition['settled'])<small>{{ $tuition['currency'] }} {{ number_format($tuition['paid']) }} paid so far</small>@endif
                @if($tuition['pending'])<small>A payment is waiting for confirmation. Your certificate follows once it is confirmed.</small>@endif
            </div>
            <div class="fee-side">
                @if($tuition['settled'])
                    <span class="status status-paid"><i class="fas fa-check" aria-hidden="true"></i>&nbsp;Paid</span>
                @else
                    <strong>{{ $tuition['currency'] }} {{ number_format($tuition['balance']) }}</strong>
                    @if($tuitionGateways->isNotEmpty())
                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="tuitionDialog"><i class="fas fa-lock" aria-hidden="true"></i> Pay tuition</button>
                    @endif
                @endif
            </div>
        </div>
    </div>
    @if(! $tuition['settled'] && $tuitionGateways->isEmpty())
    <div class="empty-note"><i class="fas fa-circle-info"></i><span>No payment method takes {{ $tuition['currency'] }} yet. Ask your church or the course team how to pay.</span></div>
    @endif
</section>

@if(! $tuition['settled'] && $tuitionGateways->isNotEmpty())
<dialog id="tuitionDialog" class="y-dialog" aria-labelledby="tuition-title" @if((! $tuition['pending'] && request()->has('course')) || ($errors->any() && old('_form') === 'tuition')) data-open-on-load @endif>
    <div class="y-dialog-head">
        <div class="section-head"><span class="help-icon"><i class="fas fa-graduation-cap" aria-hidden="true"></i></span><div><h2 id="tuition-title">Pay course tuition</h2><p class="muted">{{ $tuitionCourse->title }}</p></div></div>
        <button type="button" class="y-dialog-close" data-dialog-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="y-dialog-body">
        @if($errors->any() && old('_form') === 'tuition')
        <div class="form-errors" role="alert"><strong>Please correct the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('youth.donations.store') }}" class="giving-form">
            @csrf
            <input type="hidden" name="_form" value="tuition">
            <input type="hidden" name="course_id" value="{{ $tuitionCourse->id }}">
            <input type="hidden" name="currency" value="{{ $tuition['currency'] }}">
            <input type="hidden" name="amount" value="{{ $tuition['balance'] }}">
            <p class="tuition-amount"><span>Amount to pay</span><strong>{{ $tuition['currency'] }} {{ number_format($tuition['balance']) }}</strong></p>
            <div class="form-grid">
                <label>Payment method
                    <select name="payment_gateway_id" required>
                        <option value="">Select payment method</option>
                        @foreach($tuitionGateways as $gateway)
                            <option value="{{ $gateway->id }}" data-provider="{{ $gateway->provider }}" @selected(old('_form') === 'tuition' ? (string) old('payment_gateway_id') === (string) $gateway->id : $loop->first)>{{ $gateway->name }}{{ $gateway->is_test_mode ? ' (Test)' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Mobile Money / payment phone
                    <input type="tel" name="donor_phone" value="{{ old('_form') === 'tuition' ? old('donor_phone') : '' }}" maxlength="40" placeholder="e.g. 0772 123456">
                    <small>Needed for Mobile Money. Type it any way: 0772 123456, 772123456 or +256 772 123456.</small>
                </label>
            </div>
            @include('youth.partials.manual-payment', ['formName' => 'tuition', 'gateways' => $tuitionGateways])
            <div class="y-dialog-actions">
                <button type="button" class="btn btn-ghost" data-dialog-close>Cancel</button>
                <button class="btn btn-primary" type="submit"><i class="fas fa-lock" aria-hidden="true"></i> Pay securely</button>
            </div>
        </form>
    </div>
</dialog>
@endif
@endif

<dialog id="giveDialog" class="y-dialog large" aria-labelledby="give-title" @if(($errors->any() && ! in_array(old('_form'), ['compose', 'fee', 'tuition'], true)) || $selectedCampaign) data-open-on-load @endif>
    <div class="y-dialog-head">
        <div class="section-head"><span class="help-icon"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i></span><div><h2 id="give-title">Make a gift</h2><p class="muted">Choose a campaign and payment method. Mobile Money sends a prompt to your phone.</p></div></div>
        <button type="button" class="y-dialog-close" data-dialog-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="y-dialog-body">
        @if($errors->any() && ! in_array(old('_form'), ['compose', 'fee', 'tuition'], true))
        <div class="form-errors" role="alert"><strong>Please correct the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @if($gateways->isEmpty())
            <div class="empty-note"><i class="fas fa-circle-info"></i><span>No payment method is currently enabled. Please check again later.</span></div>
            <div class="y-dialog-actions"><button type="button" class="btn btn-ghost" data-dialog-close>Close</button></div>
        @else
        <form method="POST" action="{{ route('youth.donations.store') }}" class="giving-form">
            @csrf
            <label>Campaign
                <select name="campaign_id">
                    <option value="">General youth ministry support</option>
                    @foreach($campaigns as $campaign)
                        <option value="{{ $campaign->id }}" @selected((string)old('campaign_id',$selectedCampaign)===(string)$campaign->id)>{{ $campaign->title }}, {{ $campaign->currency }}</option>
                    @endforeach
                </select>
            </label>
            <div class="form-grid">
                <label>Amount
                    <input type="number" name="amount" min="100" step="100" value="{{ old('amount') }}" placeholder="e.g. 50000" required>
                </label>
                <label>Currency
                    <select name="currency" required>
                        @foreach($gateways->pluck('currency')->filter()->unique()->values() as $currency)
                            <option value="{{ strtoupper($currency) }}" @selected(old('currency','UGX')===strtoupper($currency))>{{ strtoupper($currency) }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="amount-presets" aria-label="Quick amounts">
                @foreach([10000, 20000, 50000, 100000] as $preset)<button type="button" class="chip" data-amount="{{ $preset }}">{{ number_format($preset) }}</button>@endforeach
            </div>
            <div class="form-grid">
                <label>Payment method
                    <select name="payment_gateway_id" required>
                        <option value="">Select payment method</option>
                        @foreach($gateways as $gateway)
                            <option value="{{ $gateway->id }}" data-provider="{{ $gateway->provider }}" @selected(old('payment_gateway_id') ? (string) old('payment_gateway_id') === (string) $gateway->id : $loop->first)>{{ $gateway->name }}, {{ strtoupper($gateway->currency) }}{{ $gateway->is_test_mode ? ' (Test)' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Mobile Money / payment phone
                    <input type="tel" name="donor_phone" value="{{ old('donor_phone') }}" maxlength="40" placeholder="e.g. 0772 123456">
                    <small>Needed for Mobile Money. Type it any way: 0772 123456, 772123456 or +256 772 123456.</small>
                </label>
            </div>
            @include('youth.partials.manual-payment', ['formName' => 'give'])
            <label class="anonymous-option"><input type="checkbox" name="is_anonymous" value="1" @checked(old('is_anonymous'))><span><strong>Give anonymously</strong><small>Your account still owns the transaction, but your name is not shown as the donor where the campaign allows anonymous giving.</small></span></label>
            <div class="y-dialog-actions">
                <button type="button" class="btn btn-ghost" data-dialog-close>Cancel</button>
                <button class="btn btn-primary" type="submit"><i class="fas fa-lock" aria-hidden="true"></i> Start secure donation</button>
            </div>
        </form>
        @endif
    </div>
</dialog>

<div class="history-tabs" role="tablist">
    <button class="history-tab active" type="button" data-history="donations"><i class="fas fa-hand-holding-heart"></i> Donation History</button>
    <button class="history-tab" type="button" data-history="contributions"><i class="fas fa-coins"></i> Other Contributions</button>
</div>

<section class="history-panel active" id="history-donations">
    <div class="card history-card">
        <div class="section-head"><div><span class="section-kicker">HISTORY</span><h2>My donations</h2></div></div>
        <div class="history-list">
        @if($donations instanceof \Illuminate\Contracts\Pagination\Paginator && $donations->count())
            @foreach($donations as $donation)
            <div class="history-row">
                <span class="history-icon"><i class="fas fa-hand-holding-heart"></i></span>
                <div><strong>{{ $donation->campaign?->title ?? 'General youth ministry support' }}</strong><small>{{ optional($donation->paid_at ?: $donation->created_at)->format('d M Y, H:i') }}</small><small>Ref: {{ $donation->receipt_number ?: $donation->reference }}</small></div>
                <div class="history-value"><strong>{{ $donation->currency }} {{ number_format((float)$donation->amount,0) }}</strong><span class="status status-{{ strtolower($donation->status) }}">{{ $donation->isAwaitingConfirmation() ? 'Awaiting confirmation' : ucfirst(str_replace('_', ' ', $donation->status)) }}</span>@if(\App\Services\Payments\DonationReceipts::isPaid($donation))<a class="history-link" href="{{ route('youth.donations.receipt', $donation) }}"><i class="fas fa-receipt" aria-hidden="true"></i> Receipt</a>@elseif($donation->status === 'pending')<button type="button" class="history-link" data-payment-watch="{{ $donation->id }}"><i class="fas fa-rotate" aria-hidden="true"></i> Check status</button>@endif</div>
            </div>
            @endforeach
            @if($donations->hasPages())<div class="pagination">{{ $donations->appends(['history'=>'donations'])->links() }}</div>@endif
        @else
            <div class="empty-state"><i class="fas fa-hand-holding-heart"></i><h3>No donation history yet</h3><p class="muted">Your giving records will appear here after you start a donation.</p></div>
        @endif
        </div>
    </div>
</section>

<section class="history-panel" id="history-contributions">
    <div class="card history-card">
        <div class="section-head"><div><span class="section-kicker">OTHER CONTRIBUTIONS</span><h2>Youth ministry payments</h2></div></div>
        <div class="history-list">
        @if($membershipPayments && $membershipPayments->count())
            @foreach($membershipPayments as $payment)
            <div class="history-row">
                <span class="history-icon"><i class="fas fa-coins"></i></span>
                <div><strong>{{ $payment->fee_name ?: 'Youth ministry contribution' }}@if($payment->fee_year), {{ $payment->fee_year }}@endif</strong><small>{{ \Illuminate\Support\Carbon::parse($payment->paid_at)->format('d M Y, H:i') }}</small>@if($payment->reference)<small>Ref: {{ $payment->reference }}</small>@endif</div>
                <div class="history-value"><strong>{{ $payment->currency }} {{ number_format((float)$payment->amount,0) }}</strong><span class="status status-{{ strtolower($payment->status) }}">{{ ucfirst($payment->status) }}</span></div>
            </div>
            @endforeach
            @if($membershipPayments->hasPages())<div class="pagination">{{ $membershipPayments->appends(['history'=>'contributions'])->links() }}</div>@endif
        @else
            @if($tuitionPayments->isEmpty())
            <div class="empty-state"><i class="fas fa-coins"></i><h3>No other contributions yet</h3><p class="muted">Membership fees and other youth-ministry payments linked to your account will appear here.</p></div>
            @endif
        @endif
        @foreach($tuitionPayments as $payment)
            <div class="history-row">
                <span class="history-icon"><i class="fas fa-graduation-cap"></i></span>
                <div><strong>Tuition: {{ $payment->course?->title ?? 'Course' }}</strong><small>{{ optional($payment->paid_at ?: $payment->created_at)->format('d M Y, H:i') }}</small><small>Ref: {{ $payment->receipt_number ?: $payment->reference }}</small></div>
                <div class="history-value"><strong>{{ $payment->currency }} {{ number_format((float) $payment->amount, 0) }}</strong><span class="status status-{{ strtolower($payment->status) }}">{{ $payment->isAwaitingConfirmation() ? 'Awaiting confirmation' : ucfirst(str_replace('_', ' ', $payment->status)) }}</span></div>
            </div>
        @endforeach
        </div>
    </div>
</section>

<dialog id="paymentStatusDialog" class="y-dialog pay-status" aria-labelledby="pay-status-title" aria-live="polite" @if(session('payment_watch')) data-watch="{{ session('payment_watch') }}" @endif data-status-url="{{ url('/my-contributions/payments/__ID__/status') }}">
    <div class="y-dialog-body pay-status-body">
        <button type="button" class="y-dialog-close pay-status-close" data-pay-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        <div class="pay-status-icon" data-pay-icon><span class="pay-spinner" aria-hidden="true"></span></div>
        <h2 id="pay-status-title" data-pay-title>Checking your payment…</h2>
        <div class="pay-status-amount" data-pay-amount></div>
        <p class="pay-status-message" data-pay-message>Please wait a moment.</p>
        <ol class="pay-steps" data-pay-steps hidden>
            <li>Unlock your phone and look for the Mobile Money prompt.</li>
            <li>Check the amount, then enter your PIN to approve.</li>
            <li>Keep this window open: it updates by itself.</li>
        </ol>
        <dl class="pay-receipt" data-pay-receipt hidden></dl>
        <p class="pay-status-note" data-pay-note hidden></p>
        <div class="pay-status-actions">
            <a class="btn btn-primary" data-pay-receipt-link hidden href="#"><i class="fas fa-receipt" aria-hidden="true"></i> View receipt</a>
            <button type="button" class="btn btn-primary" data-pay-retry hidden><i class="fas fa-rotate-right" aria-hidden="true"></i> Try again</button>
            <button type="button" class="btn btn-ghost" data-pay-close>Close</button>
        </div>
    </div>
</dialog>

<style>
.manual-pay-card{border:1px solid var(--line,#e5e7eb);border-radius:14px;background:#f8fafc;padding:14px 16px;display:grid;gap:12px}
.manual-pay-lead{margin:0;font-size:.88rem;color:#344054;font-weight:600}.manual-pay-lead i{color:var(--primary)}
.manual-pay-block h3{margin:0 0 6px;font-size:.95rem;display:flex;gap:8px;align-items:center}.manual-pay-block h3 i{color:var(--primary)}
.manual-pay-block dl{display:grid;grid-template-columns:auto 1fr;gap:5px 14px;margin:0;font-size:.9rem}.manual-pay-block dt{color:var(--muted)}.manual-pay-block dd{margin:0;font-weight:600;display:flex;gap:8px;align-items:center;flex-wrap:wrap;word-break:break-word}
.manual-pay-code{font-size:1.05rem;letter-spacing:.04em;font-family:ui-monospace,Consolas,monospace}
.manual-copy{border:1px solid var(--line,#d0d5dd);background:#fff;border-radius:8px;padding:3px 8px;font-size:.75rem;font-weight:700;color:var(--primary);cursor:pointer}
.manual-pay-note{margin:0;font-size:.85rem;color:#475467;white-space:pre-line}
.manual-pay-ref{margin-top:12px}
.manual-pay{display:grid;gap:0}
</style>
<script>
(function () {
    // Merchant code / bank transfer: show the chosen method's details and ask for the transaction ID.
    document.querySelectorAll('.giving-form').forEach(function (form) {
        var select = form.querySelector('select[name="payment_gateway_id"]');
        var box = form.querySelector('[data-manual-pay]');
        if (!select || !box) return;
        var ref = box.querySelector('[data-manual-ref]');
        var input = ref.querySelector('input');
        var phone = form.querySelector('input[name="donor_phone"]');
        var phoneLabel = phone ? phone.closest('label') : null;
        function update() {
            var option = select.options[select.selectedIndex];
            var manual = !!option && option.dataset.provider === 'manual';
            box.querySelectorAll('[data-manual-for]').forEach(function (card) { card.hidden = !manual || card.dataset.manualFor !== select.value; });
            ref.hidden = !manual;
            input.required = manual;
            input.disabled = !manual;
            if (phoneLabel) phoneLabel.hidden = manual;
        }
        select.addEventListener('change', update);
        update();
        box.addEventListener('click', function (event) {
            var button = event.target.closest('[data-copy]');
            if (!button) return;
            var done = function () { var t = button.innerHTML; button.innerHTML = '<i class="fas fa-check"></i> Copied'; setTimeout(function () { button.innerHTML = t; }, 1600); };
            if (navigator.clipboard) navigator.clipboard.writeText(button.dataset.copy).then(done, function () {}); else done();
        });
    });
})();
</script>
<style>
.tuition-amount{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:0 0 14px;padding:12px 14px;border-radius:12px;background:var(--soft,#f5f3ff)}
.tuition-amount strong{font-size:1.15rem}
.history-link{display:inline-flex;align-items:center;gap:5px;margin-top:6px;padding:0;border:0;background:none;color:var(--primary);font-weight:700;font-size:.8rem;text-decoration:none;cursor:pointer}.history-link:hover{text-decoration:underline}
.pay-status{width:min(27rem,calc(100% - 32px))}.pay-status-body{position:relative;text-align:center;padding:34px 26px 24px!important}
.pay-status-close{position:absolute;top:12px;right:12px}
.pay-status-icon{width:76px;height:76px;margin:0 auto 14px;border-radius:50%;display:grid;place-items:center;background:var(--primary-soft,#f1ecfa);color:var(--primary);font-size:2rem}
.pay-status.is-success .pay-status-icon{background:#ecfdf3;color:#039855;animation:pay-pop .35s ease}.pay-status.is-failed .pay-status-icon{background:#fef3f2;color:#d92d20;animation:pay-pop .35s ease}
@keyframes pay-pop{0%{transform:scale(.6)}70%{transform:scale(1.08)}100%{transform:scale(1)}}
.pay-spinner{width:38px;height:38px;border-radius:50%;border:4px solid currentColor;border-right-color:transparent;animation:pay-spin .9s linear infinite}
@keyframes pay-spin{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion:reduce){.pay-spinner{animation-duration:2.5s}.pay-status-icon{animation:none!important}}
.pay-status h2{margin:0 0 6px;font-size:1.35rem}.pay-status-amount{font-family:var(--font-display);font-size:1.9rem;font-weight:800;color:var(--text);margin-bottom:8px}
.pay-status-message{margin:0 auto 14px;max-width:22rem;color:#475467;line-height:1.55}
.pay-steps{text-align:left;margin:0 0 16px;padding:14px 16px 14px 34px;border-radius:12px;background:#f8fafc;border:1px solid var(--line,#e5e7eb);color:#344054;font-size:.9rem;line-height:1.6}
.pay-receipt{display:grid;grid-template-columns:auto 1fr;gap:6px 14px;text-align:left;margin:0 0 16px;padding:14px 16px;border-radius:12px;background:#f8fafc;border:1px solid var(--line,#e5e7eb);font-size:.88rem}.pay-receipt dt{color:var(--muted)}.pay-receipt dd{margin:0;font-weight:700;word-break:break-word}
.pay-status-note{margin:0 0 14px;font-size:.84rem;color:var(--muted)}
.pay-status-actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
</style>
<script>
(function () {
    var dialog = document.getElementById('paymentStatusDialog');
    if (!dialog) return;
    var $ = function (s) { return dialog.querySelector(s); };
    var timer = null, started = 0, watching = null, failures = 0;
    var WAIT_MS = 180000; // stop asking after 3 minutes; the receipt email still follows

    function show(el, on) { el.hidden = !on; }
    function icon(kind) {
        $('[data-pay-icon]').innerHTML = kind === 'success' ? '<i class="fas fa-check" aria-hidden="true"></i>'
            : kind === 'failed' ? '<i class="fas fa-xmark" aria-hidden="true"></i>'
            : kind === 'slow' ? '<i class="fas fa-hourglass-half" aria-hidden="true"></i>'
            : kind === 'awaiting' ? '<i class="fas fa-paper-plane" aria-hidden="true"></i>'
            : '<span class="pay-spinner" aria-hidden="true"></span>';
    }
    function render(data) {
        dialog.classList.toggle('is-success', data.state === 'success');
        dialog.classList.toggle('is-failed', data.state === 'failed');
        dialog.classList.toggle('is-awaiting', data.state === 'awaiting');
        icon(data.state);
        $('[data-pay-title]').textContent = data.title;
        $('[data-pay-amount]').textContent = data.amount || '';
        $('[data-pay-message]').textContent = data.message;
        show($('[data-pay-steps]'), data.state === 'pending' && data.prompt);
        var receipt = $('[data-pay-receipt]');
        receipt.innerHTML = '';
        var rows = data.state === 'success' ? [['Receipt', data.receipt_number], ['Paid with', data.method], ['Emailed to', data.emailed_to]]
            : data.state === 'awaiting' ? [['Transaction ID', data.payer_reference], ['Paid with', data.method], ['Status', 'Awaiting confirmation']]
            : [];
        if (rows.length) {
            rows.forEach(function (row) {
                if (!row[1]) return;
                var dt = document.createElement('dt'); dt.textContent = row[0];
                var dd = document.createElement('dd'); dd.textContent = row[1];
                receipt.appendChild(dt); receipt.appendChild(dd);
            });
        }
        show(receipt, receipt.children.length > 0);
        var link = $('[data-pay-receipt-link]');
        show(link, !!data.receipt_url);
        if (data.receipt_url) link.href = data.receipt_url;
        show($('[data-pay-retry]'), data.state === 'failed');
        show($('[data-pay-note]'), false);
    }
    function slow() {
        icon('slow');
        $('[data-pay-title]').textContent = 'Still waiting for confirmation';
        $('[data-pay-message]').textContent = 'We have not heard back from the payment provider yet. If you approved the payment, it will show in your history shortly and your receipt will be emailed to you.';
        show($('[data-pay-steps]'), false);
        var note = $('[data-pay-note]');
        note.textContent = 'You can close this window safely.';
        show(note, true);
    }
    function poll() {
        clearTimeout(timer);
        if (!watching) return;
        fetch(dialog.dataset.statusUrl.replace('__ID__', encodeURIComponent(watching)), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (data) {
                failures = 0;
                render(data);
                if (data.state !== 'pending') { watching = null; return; }
                if (Date.now() - started > WAIT_MS) { slow(); watching = null; return; }
                timer = setTimeout(poll, 3000);
            })
            .catch(function () {
                if (++failures > 5 || Date.now() - started > WAIT_MS) { slow(); watching = null; return; }
                timer = setTimeout(poll, 5000);
            });
    }
    function watch(id) {
        watching = String(id); started = Date.now(); failures = 0;
        dialog.classList.remove('is-success', 'is-failed', 'is-awaiting');
        icon('pending');
        $('[data-pay-title]').textContent = 'Checking your payment…';
        $('[data-pay-message]').textContent = 'Please wait a moment.';
        ['[data-pay-steps]', '[data-pay-receipt]', '[data-pay-receipt-link]', '[data-pay-retry]', '[data-pay-note]'].forEach(function (s) { show($(s), false); });
        if (!dialog.open) { typeof dialog.showModal === 'function' ? dialog.showModal() : dialog.setAttribute('open', ''); }
        poll();
    }
    function close() {
        clearTimeout(timer); watching = null;
        var finished = dialog.classList.contains('is-success') || dialog.classList.contains('is-failed') || dialog.classList.contains('is-awaiting');
        dialog.close ? dialog.close() : dialog.removeAttribute('open');
        if (finished) { var url = new URL(location.href); location.replace(url.toString()); } // refresh the history
    }
    dialog.querySelectorAll('[data-pay-close]').forEach(function (b) { b.addEventListener('click', close); });
    dialog.addEventListener('cancel', function (e) { e.preventDefault(); close(); });
    $('[data-pay-retry]').addEventListener('click', function () {
        clearTimeout(timer); watching = null;
        dialog.close ? dialog.close() : dialog.removeAttribute('open');
        var give = document.getElementById('giveDialog');
        if (give && typeof give.showModal === 'function') give.showModal();
    });
    document.querySelectorAll('[data-payment-watch]').forEach(function (b) {
        b.addEventListener('click', function () { watch(b.dataset.paymentWatch); });
    });
    if (dialog.dataset.watch) watch(dialog.dataset.watch);
})();
</script>
<style>
.form-errors{padding:13px 15px;border-radius:10px;background:#fff1f0;border:1px solid #f5b7b1;color:#8a1c16;margin-bottom:18px}.hero-give{margin-top:14px}.giving-overview{display:grid;grid-template-columns:1fr 1fr minmax(260px,1.1fr);gap:16px;margin-bottom:28px;align-items:stretch}.giving-stat{display:flex;gap:14px;align-items:flex-start}.giving-stat small{display:block;color:var(--muted);font-weight:700;font-size:.8rem;text-transform:uppercase;letter-spacing:.04em}.giving-stat strong{display:block;font-family:var(--font-display);font-size:1.5rem;margin:2px 0}.giving-stat .muted{font-size:.85rem}.giving-help h2{display:flex;gap:8px;align-items:center;font-size:1rem;margin:0 0 4px}.giving-help h2 i{color:var(--primary)}.amount-presets{display:flex;gap:8px;flex-wrap:wrap;margin-top:-4px}.amount-presets .chip{cursor:pointer;border:1.5px solid var(--line);background:#fff}.amount-presets .chip:hover{border-color:var(--primary);color:var(--primary)}.section-head{display:flex;gap:14px;align-items:flex-start}.section-head h2{margin:3px 0 5px}.section-head p{margin:0}.giving-form{display:grid;gap:14px}.giving-form label{font-size:.84rem;font-weight:800;color:#344054}.giving-form select,.giving-form input{width:100%;margin-top:6px;border:1px solid #d0d5dd;border-radius:10px;padding:11px 12px;background:#fff}.giving-form label>small{display:block;margin-top:5px;color:var(--muted);font-weight:500}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.anonymous-option{display:flex;gap:10px;align-items:flex-start;padding:12px;border:1px solid var(--border);border-radius:10px;background:var(--surface-soft)}.anonymous-option input{width:auto;margin:4px 0 0}.anonymous-option strong,.anonymous-option small{display:block}.anonymous-option small{margin-top:3px;color:var(--muted);font-weight:500}.empty-note{display:flex;gap:10px;padding:14px;border-radius:10px;background:#fffaeb;color:#92400e}.help-icon{width:48px;height:48px;border-radius:12px;background:var(--primary-soft);color:var(--primary);display:flex;align-items:center;justify-content:center;font-size:1.15rem}.help-icon i,.history-icon i{line-height:1}.help-points{display:grid;gap:9px;margin-top:10px}.help-points span{display:flex;gap:9px;align-items:center;font-weight:700;font-size:.88rem}.help-points i{width:18px;color:var(--primary)}.history-tabs{display:flex;gap:6px;border-bottom:1px solid var(--border);margin-bottom:16px;overflow-x:auto}.history-tab{border:0;background:transparent;padding:10px 13px;font-weight:800;color:var(--muted);border-bottom:3px solid transparent;cursor:pointer;white-space:nowrap}.history-tab:hover,.history-tab.active{color:var(--primary);background:var(--primary-soft)}.history-tab.active{border-color:var(--primary)}.history-panel{display:none}.history-panel.active{display:block}.history-card{padding:18px}.history-list{display:grid;gap:9px}.history-row{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:12px;align-items:center;padding:11px;border:1px solid var(--border);border-radius:10px;background:#fff}.history-icon{width:40px;height:40px;border-radius:10px;background:var(--primary-soft);color:var(--primary);display:flex;align-items:center;justify-content:center}.history-row strong,.history-row small{display:block}.history-row small{font-size:.75rem;color:var(--muted);margin-top:2px}.history-value{text-align:right}.status{display:inline-flex;margin-top:4px;padding:3px 7px;border-radius:999px;background:#f2f4f7;color:#475467;font-size:.68rem;font-weight:800}.status-paid,.status-completed,.status-successful,.status-success{background:#ecfdf3;color:#067647}.status-pending{background:#fffaeb;color:#b54708}.status-failed,.status-cancelled{background:#fff1f3;color:#c01048}.empty-state{text-align:center;padding:28px}.fees-card{padding:18px;margin-bottom:24px}.fee-list{display:grid;gap:9px;margin-top:14px}.fee-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:14px;align-items:center;padding:13px 14px;border:1px solid var(--border);border-radius:12px;background:#fff}.fee-row.is-paid{background:var(--surface-soft)}.fee-main strong,.fee-main small{display:block}.fee-main small{font-size:.78rem;color:var(--muted);margin-top:2px}.fee-progress{height:6px;border-radius:99px;background:#eef0f3;margin:8px 0 2px;max-width:320px;overflow:hidden}.fee-progress span{display:block;height:100%;border-radius:99px;background:var(--primary)}.fee-side{display:flex;flex-direction:column;align-items:flex-end;gap:6px;text-align:right}.fee-side .status{margin-top:0}.btn-sm{padding:7px 12px;font-size:.82rem}@media(max-width:620px){.fee-row{grid-template-columns:1fr}.fee-side{align-items:flex-start;text-align:left}}.empty-state>i{font-size:1.8rem;color:var(--primary);margin-bottom:8px}@media(max-width:980px){.giving-overview{grid-template-columns:1fr 1fr}.giving-help{grid-column:1/-1}}@media(max-width:560px){.giving-overview{grid-template-columns:1fr}}@media(max-width:620px){.form-grid{grid-template-columns:1fr}.history-row{grid-template-columns:auto 1fr}.history-value{grid-column:2;text-align:left}}
</style>
<script>
document.querySelectorAll('[data-amount]').forEach(b=>b.addEventListener('click',()=>{const i=document.querySelector('#giveDialog [name=amount]');if(i){i.value=b.dataset.amount;i.focus()}}));
document.addEventListener('DOMContentLoaded',()=>{const requested=new URL(window.location.href).searchParams.get('history');if(requested==='contributions'){document.querySelectorAll('.history-tab').forEach(b=>b.classList.toggle('active',b.dataset.history==='contributions'));document.querySelectorAll('.history-panel').forEach(p=>p.classList.toggle('active',p.id==='history-contributions'));}document.querySelectorAll('.history-tab').forEach(btn=>btn.addEventListener('click',()=>{document.querySelectorAll('.history-tab').forEach(b=>b.classList.remove('active'));document.querySelectorAll('.history-panel').forEach(p=>p.classList.remove('active'));btn.classList.add('active');document.getElementById('history-'+btn.dataset.history)?.classList.add('active')}));});
(function () {
    var dialog = document.getElementById('feeDialog');
    if (!dialog) return;
    var field = function (name) { return dialog.querySelector('[data-fee-field="' + name + '"]'); };
    var select = dialog.querySelector('[data-fee-gateways]');
    function openFee(button, keepAmount) {
        var currency = button.dataset.feeCurrency;
        var remaining = Number(button.dataset.feeRemaining);
        var minimum = Number(button.dataset.feeMinimum);
        field('id').value = button.dataset.feeId;
        field('currency').value = currency;
        var amount = field('amount');
        amount.min = minimum; amount.max = remaining;
        if (!keepAmount || !amount.value) amount.value = remaining;
        dialog.querySelector('[data-fee-label]').textContent = button.dataset.feeName;
        dialog.querySelector('[data-fee-currency-label]').textContent = currency;
        dialog.querySelector('[data-fee-hint]').textContent = 'You can pay all ' + currency + ' ' + remaining.toLocaleString() + ' now, or part of it (at least ' + minimum.toLocaleString() + ').';
        var usable = 0;
        Array.prototype.forEach.call(select.options, function (option) {
            if (!option.value) return;
            var ok = option.dataset.currency === currency;
            option.hidden = !ok; option.disabled = !ok;
            if (ok) usable++;
            if (!ok && option.selected) select.value = '';
        });
        // Preselect the first method that takes this currency.
        if (!select.value) {
            var first = Array.prototype.find.call(select.options, function (o) { return o.value && !o.disabled; });
            if (first) select.value = first.value;
        }
        dialog.querySelector('[data-fee-no-gateway]').hidden = usable !== 0;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        if (typeof dialog.showModal === 'function' && !dialog.open) dialog.showModal();
    }
    document.querySelectorAll('[data-pay-fee]').forEach(function (button) {
        button.addEventListener('click', function () { openFee(button, false); });
    });
    var onLoad = document.querySelector('[data-pay-fee][data-pay-on-load]');
    if (onLoad) openFee(onLoad, true);
})();
</script>
@endsection

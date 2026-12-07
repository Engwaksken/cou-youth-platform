{{--
    Merchant code / bank transfer details for each such payment method, shown when it is
    chosen in the form's payment method list, with the transaction ID field.
    $gateways: the gateways offered;  $formName: which form ('give', 'fee' or 'tuition') for old input.
--}}
@php
    $manualGateways = $gateways->filter(fn ($g) => \App\Services\Payments\ManualPayments::isManual($g->provider));
    $isThisForm = old('_form', 'give') === $formName || ($formName === 'give' && ! in_array(old('_form'), ['fee', 'compose', 'tuition'], true));
@endphp
@if($manualGateways->isNotEmpty())
<div class="manual-pay" data-manual-pay>
    @foreach($manualGateways as $gateway)
        @php $d = \App\Services\Payments\ManualPayments::details($gateway); @endphp
        <div class="manual-pay-card" data-manual-for="{{ $gateway->id }}" hidden>
            <p class="manual-pay-lead"><i class="fas fa-circle-info" aria-hidden="true"></i> Pay using these details first, then enter the transaction ID below.</p>
            @if($d['merchant'])
                <div class="manual-pay-block">
                    <h3><i class="fas fa-mobile-screen-button" aria-hidden="true"></i> {{ $d['merchant']['network'] }}</h3>
                    <dl>
                        <dt>Merchant code</dt><dd><strong class="manual-pay-code">{{ $d['merchant']['code'] }}</strong> <button type="button" class="manual-copy" data-copy="{{ $d['merchant']['code'] }}"><i class="fas fa-copy" aria-hidden="true"></i> Copy</button></dd>
                        @isset($d['merchant']['name'])<dt>Merchant name</dt><dd>{{ $d['merchant']['name'] }}</dd>@endisset
                        @isset($d['merchant']['ussd'])<dt>Dial</dt><dd><a href="tel:{{ str_replace('#', '%23', preg_replace('/\s+/', '', $d['merchant']['ussd'])) }}">{{ $d['merchant']['ussd'] }}</a></dd>@endisset
                    </dl>
                </div>
            @endif
            @if($d['bank'])
                <div class="manual-pay-block">
                    <h3><i class="fas fa-building-columns" aria-hidden="true"></i> {{ $d['bank']['bank'] ?? 'Bank transfer' }}</h3>
                    <dl>
                        @isset($d['bank']['account_name'])<dt>Account name</dt><dd>{{ $d['bank']['account_name'] }}</dd>@endisset
                        <dt>Account number</dt><dd><strong class="manual-pay-code">{{ $d['bank']['account_number'] }}</strong> <button type="button" class="manual-copy" data-copy="{{ $d['bank']['account_number'] }}"><i class="fas fa-copy" aria-hidden="true"></i> Copy</button></dd>
                        @isset($d['bank']['branch'])<dt>Branch</dt><dd>{{ $d['bank']['branch'] }}</dd>@endisset
                        @isset($d['bank']['swift'])<dt>SWIFT / BIC</dt><dd>{{ $d['bank']['swift'] }}</dd>@endisset
                    </dl>
                </div>
            @endif
            @if($d['instructions'])<p class="manual-pay-note">{{ $d['instructions'] }}</p>@endif
        </div>
    @endforeach
    <label class="manual-pay-ref" data-manual-ref hidden>Transaction ID / payment reference
        <input type="text" name="payer_reference" value="{{ $isThisForm ? old('payer_reference') : '' }}" maxlength="100" placeholder="e.g. 12345678901 from your SMS or bank slip" autocomplete="off">
        <small>From the Mobile Money confirmation SMS, or the bank deposit slip / transfer receipt. We use it to find your payment before confirming it.</small>
    </label>
</div>
@endif

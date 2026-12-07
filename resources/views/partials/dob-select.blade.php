{{-- Date of birth as Day / Month / Year dropdowns. Submits a single Y-m-d "date_of_birth" field.
     Params: $value (Y-m-d or empty), $id (base id, default date_of_birth), $selectClass, $required (default true). --}}
@php
    $dobId = $id ?? 'date_of_birth';
    $dobName = $name ?? 'date_of_birth';
    $dobClass = $selectClass ?? '';
    $dobRequired = $required ?? true;
    $dobParts = preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) ($value ?? ''), $m) ? [(int) $m[1], (int) $m[2], (int) $m[3]] : [null, null, null];
    [$dobYear, $dobMonth, $dobDay] = $dobParts;
    $thisYear = (int) now()->format('Y');
    $dobMonths = ['January','February','March','April','May','June','July','August','September','October','November','December'];
@endphp
<div class="dob-select" data-dob-select>
    <input type="hidden" name="{{ $dobName }}" value="{{ $dobYear ? sprintf('%04d-%02d-%02d', $dobYear, $dobMonth, $dobDay) : '' }}" data-dob-value>
    <select id="{{ $dobId }}" class="{{ $dobClass }}" aria-label="Day" data-dob-day @if($dobRequired) required @endif autocomplete="bday-day">
        <option value="">Day</option>
        @for($d = 1; $d <= 31; $d++)
            <option value="{{ $d }}" @selected($dobDay === $d)>{{ $d }}</option>
        @endfor
    </select>
    <select id="{{ $dobId }}_month" class="{{ $dobClass }}" aria-label="Month" data-dob-month @if($dobRequired) required @endif autocomplete="bday-month">
        <option value="">Month</option>
        @foreach($dobMonths as $i => $monthName)
            <option value="{{ $i + 1 }}" @selected($dobMonth === $i + 1)>{{ $monthName }}</option>
        @endforeach
    </select>
    <select id="{{ $dobId }}_year" class="{{ $dobClass }}" aria-label="Year" data-dob-year @if($dobRequired) required @endif autocomplete="bday-year">
        <option value="">Year</option>
        @for($y = $thisYear; $y >= $thisYear - 100; $y--)
            <option value="{{ $y }}" @selected($dobYear === $y)>{{ $y }}</option>
        @endfor
    </select>
</div>
@once
<style>
    .dob-select{display:grid;grid-template-columns:minmax(0,.8fr) minmax(0,1.4fr) minmax(0,1fr);gap:8px;width:100%}
    .dob-select select{width:100%;min-width:0}
</style>
<script>
(function () {
    function daysIn(month, year) { return new Date(year || 2000, month, 0).getDate(); }
    function bind(box) {
        var day = box.querySelector('[data-dob-day]');
        var month = box.querySelector('[data-dob-month]');
        var year = box.querySelector('[data-dob-year]');
        var out = box.querySelector('[data-dob-value]');
        function sync() {
            var m = parseInt(month.value, 10), y = parseInt(year.value, 10);
            // Hide days that don't exist in the chosen month (e.g. 31 June, 29 Feb in a non-leap year).
            var max = m ? daysIn(m, y || 2000) : 31;
            Array.prototype.forEach.call(day.options, function (o) {
                if (!o.value) return;
                var off = parseInt(o.value, 10) > max;
                o.disabled = off; o.hidden = off;
            });
            if (day.value && parseInt(day.value, 10) > max) day.value = '';
            var d = parseInt(day.value, 10);
            out.value = (d && m && y) ? y + '-' + String(m).padStart(2, '0') + '-' + String(d).padStart(2, '0') : '';
        }
        [day, month, year].forEach(function (s) { s.addEventListener('change', sync); });
        sync();
    }
    function start() { document.querySelectorAll('[data-dob-select]').forEach(bind); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
</script>
@endonce

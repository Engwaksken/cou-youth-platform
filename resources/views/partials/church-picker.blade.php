{{--
    Local church picker tied to a diocese select.
    Shows only the churches in the chosen diocese, plus "Other" to type a church that is not listed.
    Options are rebuilt from data, because hidden <option>s still show on iPhone Safari.

    Params: $churches (LocalChurches::all()), $dioceseSelect (CSS selector), $selectedChurch, $otherChurch,
            $selectClass, $inputClass (optional CSS classes), $id (optional select id)
--}}
@php
    $pickerId = $id ?? 'church-picker-'.\Illuminate\Support\Str::random(6);
    $selectedChurch = (string) ($selectedChurch ?? '');
    $otherChurch = (string) ($otherChurch ?? '');
    if ($selectedChurch === '' && $otherChurch !== '') {
        $selectedChurch = \App\Support\LocalChurches::OTHER;
    }
    $churchData = collect($churches)->map(fn ($c) => [
        'id' => (int) $c->id,
        'd' => (int) $c->diocese_id,
        'n' => $c->name.($c->parish ? " ({$c->parish})" : ''),
    ])->values();
@endphp
<select id="{{ $pickerId }}" name="organisation_unit_id" class="{{ $selectClass ?? '' }}" data-selected="{{ $selectedChurch }}" aria-describedby="{{ $pickerId }}-help">
    <option value="">Choose your diocese first</option>
</select>
<div id="{{ $pickerId }}-other" class="church-other" @if($selectedChurch !== \App\Support\LocalChurches::OTHER) hidden @endif>
    <label for="{{ $pickerId }}-other-input" class="church-other-label">Your church's name</label>
    <input id="{{ $pickerId }}-other-input" type="text" name="other_church_name" class="{{ $inputClass ?? '' }}" maxlength="190" value="{{ $otherChurch }}" placeholder="e.g. St Paul's Church, Ntinda" autocomplete="off">
</div>
<small id="{{ $pickerId }}-help">Only churches in your diocese are listed. Not there? Choose "Other" and type it in.</small>
<style>.church-other{margin-top:8px}.church-other[hidden]{display:none!important}.church-other-label{display:block;font-weight:700;margin-bottom:4px}</style>
<script>
(function () {
    const churches = @json($churchData);
    const select = document.getElementById(@json($pickerId));
    const otherWrap = document.getElementById(@json($pickerId.'-other'));
    const otherInput = document.getElementById(@json($pickerId.'-other-input'));
    const diocese = document.querySelector(@json($dioceseSelect));
    if (!select || !diocese) return;

    const option = (value, text) => { const o = document.createElement('option'); o.value = value; o.textContent = text; return o; };

    function toggleOther() {
        const isOther = select.value === 'other';
        otherWrap.hidden = !isOther;
        otherInput.required = isOther;
        if (isOther && document.activeElement === select) otherInput.focus();
    }

    function render(keep) {
        const wanted = keep ? select.dataset.selected : '';
        const dioceseId = parseInt(diocese.value, 10);
        select.replaceChildren();
        if (!dioceseId) {
            select.append(option('', 'Choose your diocese first'));
            select.disabled = true;
        } else {
            const list = churches.filter(c => c.d === dioceseId);
            select.disabled = false;
            select.append(option('', list.length ? 'Choose your local church' : 'No churches listed yet'));
            list.forEach(c => select.append(option(String(c.id), c.n)));
            select.append(option('other', 'Other (type my church)'));
            if (wanted && [...select.options].some(o => o.value === wanted)) select.value = wanted;
        }
        toggleOther();
    }

    diocese.addEventListener('change', () => { select.dataset.selected = ''; render(false); });
    select.addEventListener('change', toggleOther);
    render(true);
})();
</script>

<div {{ $attributes->merge(['class' => 'user-select']) }}>
    <label for="{{ $inputId }}">{{ $label }}</label>
    @if($users->count() > 15)
        <input type="search" class="user-select-filter" placeholder="Type to filter names" aria-label="Filter {{ strtolower($label) }} list" data-user-select-filter="{{ $inputId }}">
    @endif
    <select id="{{ $inputId }}" name="{{ $name }}" @required($required)>
        <option value="">{{ $emptyLabel }}</option>
        @foreach($users as $person)
            <option value="{{ $person->id }}" @selected((string) $selected === (string) $person->id)>{{ $person->name }}@if($person->email) ({{ $person->email }})@endif</option>
        @endforeach
    </select>
    @if($truncated)<small class="muted">Showing the first {{ \App\View\Components\Admin\UserSelect::LIMIT }} people. Type a name to filter the list.</small>@endif
</div>
@once
<style>
.user-select{display:grid;gap:6px;font-size:.8125rem;font-weight:700;color:#475467}.user-select select,.user-select input{width:100%;border:1px solid #d0d5dd;border-radius:10px;padding:10px 11px;background:#fff;font-weight:400}
</style>
<script>
document.addEventListener('input', function (event) {
    var input = event.target.closest('[data-user-select-filter]');
    if (!input) return;
    var select = document.getElementById(input.getAttribute('data-user-select-filter'));
    if (!select) return;
    var term = input.value.trim().toLowerCase();
    Array.prototype.forEach.call(select.options, function (option, index) {
        if (index === 0) return;
        option.hidden = term !== '' && option.text.toLowerCase().indexOf(term) === -1 && !option.selected;
    });
});
</script>
@endonce

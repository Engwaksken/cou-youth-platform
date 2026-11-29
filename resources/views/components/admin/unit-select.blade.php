<label {{ $attributes->only('class') }}>{{ $label }}<select name="{{ $name }}" @required($required || ! $allowAll)>
    @if($allowAll)
        <option value="">{{ $allLabel }}</option>
    @else
        <option value="" disabled @selected($selected === null || $selected === '')>Select a church unit</option>
    @endif
    @foreach($units as $unit)
        <option value="{{ $unit->id }}" @selected((string) $selected === (string) $unit->id)>{{ $unit->name }}@if($unit->type) ({{ $typeLabel($unit->type) }})@endif</option>
    @endforeach
</select></label>

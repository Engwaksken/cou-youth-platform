@aware(['prefix', 'tabs' => []])
@props(['name'])
<div class="form-tabs-panel" role="tabpanel" id="{{ $prefix }}-{{ $name }}" aria-labelledby="{{ $prefix }}-{{ $name }}-tab" @if(array_key_first($tabs) !== $name) hidden @endif>
    {{ $slot }}
</div>

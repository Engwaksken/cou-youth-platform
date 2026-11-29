{{--
    Tabbed sections for long modal forms, so people switch sections instead of scrolling.
    Usage:
      <x-admin.form-tabs prefix="event-12" :tabs="['basics' => 'Basics', 'poster' => 'Poster']">
          <x-admin.form-tab name="basics"> ...fields... </x-admin.form-tab>
          <x-admin.form-tab name="poster"> ...fields... </x-admin.form-tab>
      </x-admin.form-tabs>
    "prefix" must be unique on the page (one per modal). Behaviour lives in partials/admin-form-tabs.
--}}
@props(['tabs' => [], 'prefix'])
<div class="form-tabs" data-form-tabs>
    <div class="form-tabs-list" role="tablist">
        @foreach($tabs as $key => $label)
            <button type="button" role="tab" id="{{ $prefix }}-{{ $key }}-tab" aria-controls="{{ $prefix }}-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}">{{ $label }}<span class="form-tab-flag" hidden aria-hidden="true"></span></button>
        @endforeach
    </div>
    {{ $slot }}
</div>

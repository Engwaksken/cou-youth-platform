{{-- Shared create/edit event fields. Expects optional $event (null when creating). --}}
@php
    $event = $event ?? null;
    $idPrefix = $event ? 'event-'.$event->id : 'event-new';
    $dt = fn ($value) => $value ? $value->format('Y-m-d\TH:i') : null;
@endphp
<x-admin.form-tabs :prefix="$idPrefix" :tabs="['basics' => 'Basics', 'place' => 'Location & contact', 'registration' => 'Registration', 'poster' => 'Poster']">
    <x-admin.form-tab name="basics">
        <div class="form-grid">
            <label>Event name<input name="title" value="{{ $event?->title }}" required maxlength="200" placeholder="e.g. Youth Conference 2026"></label>
            <label>Category<input name="category" value="{{ $event?->category }}" maxlength="100" list="event-category-options" placeholder="e.g. Conference"><small class="field-hint">Use <strong>mission</strong> to list it under Mission opportunities.</small></label>
            <label>Status<select name="status">@foreach(['draft','published','cancelled','completed'] as $status)<option value="{{ $status }}" @selected(($event?->status ?? 'draft') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
            <label>Start date/time<input name="starts_at" type="datetime-local" value="{{ $dt($event?->starts_at) }}" required></label>
            <label>End date/time<input name="ends_at" type="datetime-local" value="{{ $dt($event?->ends_at) }}"></label>
            <x-admin.unit-select :selected="$event?->organisation_unit_id" />
            <label>Theme<input name="theme" value="{{ $event?->theme }}" maxlength="200" placeholder="e.g. Rooted in Faith"></label>
            <label>Speaker<input name="speaker" value="{{ $event?->speaker }}" maxlength="160" placeholder="e.g. John Doe"></label>
            <label>Organizer<input name="organizer" value="{{ $event?->organizer }}" maxlength="160" placeholder="e.g. Youth Ministry"></label>
            <label class="span-2">Description<textarea name="description" rows="4" placeholder="Event details...">{{ $event?->description }}</textarea></label>
        </div>
    </x-admin.form-tab>

    <x-admin.form-tab name="place">
        <div class="form-grid">
            <label>Venue<input name="venue" value="{{ $event?->venue }}" maxlength="200" placeholder="e.g. Main Hall"></label>
            <label>Contact person<input name="contact_name" value="{{ $event?->contact_name }}" maxlength="160" placeholder="e.g. Youth Coordinator"></label>
            <label>Contact phone<input name="contact_phone" value="{{ $event?->contact_phone }}" maxlength="40" inputmode="tel" placeholder="e.g. 0770000000"></label>
            <label>Contact email<input name="contact_email" type="email" value="{{ $event?->contact_email }}" maxlength="254" placeholder="youth@example.org"></label>
            <label class="span-2">Directions<textarea name="directions" rows="4" maxlength="5000" placeholder="How to get there, parking, landmarks...">{{ $event?->directions }}</textarea></label>
        </div>
    </x-admin.form-tab>

    <x-admin.form-tab name="registration">
        <div class="form-grid">
            <label class="checkbox span-2"><input type="hidden" name="registration_required" value="0"><input type="checkbox" name="registration_required" value="1" @checked($event?->registration_required)> Registration required</label>
            <label>Registration deadline<input name="registration_deadline" type="datetime-local" value="{{ $dt($event?->registration_deadline) }}"></label>
            <label>Capacity<input name="capacity" type="number" min="1" value="{{ $event?->capacity }}" placeholder="Blank for unlimited"></label>
            <label>Fee<input placeholder="0 for a free event" name="fee" type="number" step="0.01" min="0" value="{{ $event?->fee ?? 0 }}"></label>
            <label>Currency<input placeholder="UGX" name="currency" value="{{ $event?->currency ?? 'UGX' }}" maxlength="3" required></label>
            <label class="checkbox span-2"><input type="hidden" name="allow_external_registration" value="0"><input type="checkbox" name="allow_external_registration" value="1" @checked($event?->allow_external_registration)> Register through an external link instead</label>
            <label class="span-2">External registration URL<input name="external_registration_url" type="url" value="{{ $event?->external_registration_url }}" maxlength="500" placeholder="https://..."></label>
        </div>
    </x-admin.form-tab>

    <x-admin.form-tab name="poster">
        <div class="form-grid">
            @if($event?->poster_path)
                <div class="poster-current span-2">
                    <img src="{{ asset('storage/'.$event->poster_path) }}" alt="Current poster for {{ $event->title }}">
                    <label class="checkbox"><input type="hidden" name="remove_poster" value="0"><input type="checkbox" name="remove_poster" value="1"> Remove current poster</label>
                </div>
            @endif
            <label class="span-2">{{ $event?->poster_path ? 'Replace poster' : 'Upload poster' }}<input name="poster" type="file" accept="image/jpeg,image/png,image/webp" id="{{ $idPrefix }}-poster"><small class="field-hint">JPG, PNG or WebP, up to 5 MB, at least 320×180 px.</small></label>
        </div>
    </x-admin.form-tab>
</x-admin.form-tabs>

{{-- Mission team fields. Expects $team (null when creating), $statusLabels, $missionEvents. --}}
<x-admin.form-tabs :prefix="'mission-'.($team?->id ?? 'new')" :tabs="['details' => 'Team details', 'about' => 'About & prayer']">
    <x-admin.form-tab name="details">
        <div class="form-grid">
            <label>Team name<input name="name" value="{{ $team?->name }}" required maxlength="180" placeholder="e.g. Karamoja Outreach 2027"></label>
            <label>Status<select name="status">@foreach($statusLabels as $value => $label)<option value="{{ $value }}" @selected(($team?->status ?? 'forming') === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>Location<input name="location" value="{{ $team?->location }}" maxlength="200" placeholder="e.g. Kotido District"></label>
            <x-admin.unit-select :selected="$team?->organisation_unit_id" />
            <label>Starts<input name="starts_on" type="date" value="{{ $team?->starts_on?->format('Y-m-d') }}"></label>
            <label>Ends<input name="ends_on" type="date" value="{{ $team?->ends_on?->format('Y-m-d') }}"></label>
            <label>Linked mission event<select name="event_id"><option value="">None</option>@foreach($missionEvents as $event)<option value="{{ $event->id }}" @selected($team?->event_id === $event->id)>{{ $event->title }} ({{ $event->starts_at?->format('d M Y') }})</option>@endforeach</select></label>
            <x-admin.user-select name="coordinator_id" label="Coordinator" :selected="$team?->coordinator_id" />
        </div>
    </x-admin.form-tab>
    <x-admin.form-tab name="about">
        <div class="form-grid">
            <label class="span-full">Description<textarea name="description" rows="6" maxlength="5000" placeholder="What the team will do and why">{{ $team?->description }}</textarea></label>
            <label class="span-full">Prayer points<textarea name="prayer_points" rows="5" maxlength="3000" placeholder="One per line. Shown publicly so people can pray for the team.">{{ $team?->prayer_points }}</textarea></label>
        </div>
    </x-admin.form-tab>
</x-admin.form-tabs>

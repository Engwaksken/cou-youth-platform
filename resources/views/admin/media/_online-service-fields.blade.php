@php($s=$service)
<x-admin.form-tabs :prefix="'service-'.($s->id ?? 'new')" :tabs="['details' => 'Service details', 'about' => 'Description & thumbnail']">
<x-admin.form-tab name="details">
<div class="form-grid">
<label>Title<input placeholder="e.g. Sunday youth service" name="title" required value="{{ old('title',$s->title ?? '') }}"></label>
<label>Platform<select name="platform">@foreach(['YouTube','Facebook','Zoom','Teams','Other'] as $p)<option @selected(old('platform',$s->platform ?? 'YouTube')===$p)>{{ $p }}</option>@endforeach</select></label>
<label>Status<select name="status">@foreach(['scheduled','live','completed','cancelled'] as $st)<option value="{{ $st }}" @selected(old('status',$s->status ?? 'scheduled')===$st)>{{ ucfirst($st) }}</option>@endforeach</select></label>
<label class="span-2">Stream URL<input placeholder="e.g. https://www.youtube.com/live/..." type="url" name="stream_url" required value="{{ old('stream_url',$s->stream_url ?? '') }}"></label>
<label>Starts at<input type="datetime-local" name="starts_at" required value="{{ old('starts_at',isset($s->starts_at)?\Illuminate\Support\Carbon::parse($s->starts_at)->format('Y-m-d\TH:i'):'') }}"></label>
<label>Ends at<input type="datetime-local" name="ends_at" value="{{ old('ends_at',isset($s->ends_at)&&$s->ends_at?\Illuminate\Support\Carbon::parse($s->ends_at)->format('Y-m-d\TH:i'):'') }}"></label>
<label>Speaker / preacher<input placeholder="e.g. Rev. Canon John Doe" name="speaker" value="{{ old('speaker',$s->speaker ?? '') }}"></label>
<label>Recurrence<input name="recurrence" placeholder="e.g. Weekly Sunday" value="{{ old('recurrence',$s->recurrence ?? '') }}"></label>
</div>
</x-admin.form-tab>
<x-admin.form-tab name="about">
<div class="form-grid">
<label class="span-full">Description<textarea placeholder="What the service is about" name="description" rows="6">{{ old('description',$s->description ?? '') }}</textarea></label>
<label>Thumbnail<input type="file" name="thumbnail" accept="image/png,image/jpeg,image/webp"></label>
</div>
</x-admin.form-tab>
</x-admin.form-tabs>

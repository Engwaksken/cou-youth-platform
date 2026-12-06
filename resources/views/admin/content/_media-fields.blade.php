{{-- Image, video and link fields for the content add/edit forms. $item is null when adding. --}}
@php $item = $item ?? null; @endphp
<div class="form-grid">
    <label class="span-2">Image
        <input type="file" name="image_file" accept="{{ \App\Models\Content::IMAGE_ACCEPT }}">
    </label>
    <small class="field-hint">Shown at the top of the post and as its picture in lists. JPG, PNG, WebP or GIF, any size: large photos are compressed automatically.@if($item?->featured_image) Choosing a new image replaces the current one.@endif</small>
    @if($item?->featured_image)
        <div class="media-current span-2">
            <img src="{{ $item->image_url }}" alt="Current image">
            <label class="checkbox"><input type="checkbox" name="remove_image" value="1"> Remove this image</label>
        </div>
    @endif

    <label class="span-2">Video
        <input type="file" name="video_file" accept="{{ \App\Models\Content::VIDEO_ACCEPT }}">
    </label>
    <small class="field-hint">Plays on the post page. MP4, WebM or MOV, up to {{ intdiv(\App\Models\Content::VIDEO_MAX_KB, 1024) }} MB. For long videos, upload to YouTube and paste the link below instead.@if($item?->video_path) Choosing a new video replaces the current one.@endif</small>
    @if($item?->video_path)
        <div class="media-current span-2">
            <video src="{{ $item->video_url }}" controls preload="metadata"></video>
            <label class="checkbox"><input type="checkbox" name="remove_video" value="1"> Remove this video</label>
        </div>
    @endif

    <label class="span-2">Link (URL)
        <input type="url" name="external_url" value="{{ old('external_url', $item?->external_url) }}" maxlength="2048" placeholder="https://www.youtube.com/watch?v=… or https://example.org/page">
    </label>
    <small class="field-hint">YouTube and Vimeo links play inside the post. Any other link shows as an “Open link” button.</small>

    <div class="span-2 action-link-fields">
        <strong class="field-group-title"><i class="fas fa-hand-pointer"></i> Action button</strong>
        <small class="field-hint">A button youth tap to apply, register or find out more, e.g. an application form for an opportunity or scholarship. Shown at the top of the post on the website and in the app.</small>
    </div>
    <label>Button link (URL)
        <input type="url" name="action_url" value="{{ old('action_url', $item?->action_url) }}" maxlength="2048" placeholder="https://forms.gle/… or https://example.org/apply">
    </label>
    <label>Button text
        <input type="text" name="action_label" value="{{ old('action_label', $item?->action_label) }}" maxlength="40" list="content-action-labels" placeholder="Apply now">
    </label>
    <small class="field-hint">Leave the text empty to use one that suits the post: “Apply now” for opportunities, scholarships and careers, “Sign up” for volunteering and missions, otherwise “Learn more”.</small>
</div>
@once
<datalist id="content-action-labels">
    @foreach(\App\Models\Content::ACTION_LABELS as $label)<option value="{{ $label }}">@endforeach
</datalist>
<style>.action-link-fields{margin-top:10px;padding-top:12px;border-top:1px solid var(--border)}.field-group-title{display:flex;gap:8px;align-items:center;color:var(--primary);font-size:.95rem}</style>
@endonce

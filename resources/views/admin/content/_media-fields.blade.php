{{-- Image, video and link fields for the content add/edit forms. $item is null when adding. --}}
@php $item = $item ?? null; @endphp
<div class="form-grid">
    <label class="span-2">Image
        <input type="file" name="image_file" accept="{{ \App\Models\Content::IMAGE_ACCEPT }}">
    </label>
    <small class="field-hint">Shown at the top of the post and as its picture in lists. JPG, PNG, WebP or GIF, up to {{ intdiv(\App\Models\Content::IMAGE_MAX_KB, 1024) }} MB.@if($item?->featured_image) Choosing a new image replaces the current one.@endif</small>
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
</div>

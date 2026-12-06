<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Content;
use App\Services\Access\HierarchyScopeService;
use App\Services\Notifications\PlatformUpdateNotificationService;
use App\Support\ImageCompressor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ContentController extends Controller
{
    public function __construct(
        private HierarchyScopeService $scope,
        private PlatformUpdateNotificationService $updates,
    ) {}

    public function index(Request $request)
    {
        $base = Content::query();
        $this->scope->scopeQuery($base, $request->user());

        $query = (clone $base)->latest();
        $search = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', '');
        $status = (string) $request->query('status', '');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('summary', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%");
            });
        }
        if ($type !== '') $query->where('type', $type);
        if ($status !== '') $query->where('status', $status);

        return view('admin.content.index', [
            'items' => $query->paginate(12)->withQueryString(),
            'stats' => [
                'total' => (clone $base)->count(),
                'published' => (clone $base)->where('status', 'published')->count(),
                'draft' => (clone $base)->where('status', 'draft')->count(),
                'pending' => (clone $base)->where('status', 'pending')->count(),
            ],
            'typeCounts' => (clone $base)->selectRaw('type, COUNT(*) total')->groupBy('type')->pluck('total', 'type'),
            'filters' => ['q' => $search, 'type' => $type, 'status' => $status],
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);
        if ($redirect = $this->officialPublishingCheck($request, $data)) {
            return $redirect;
        }
        $data = $this->applyMedia($request, $data);
        $data['created_by'] = $request->user()->id;
        $data['slug'] = $this->uniqueSlug($data['title']);
        if (($data['status'] ?? 'draft') === 'published') $data['published_at'] = now();

        $content = Content::create($data);

        if ($content->status === 'published') {
            $this->updates->notifyYouth(
                'New '.str_replace('_', ' ', $content->type).': '.$content->title,
                $content->summary ?: 'New content has been published on the Church of Uganda Youth Platform.',
                route('public.news.show', $content),
                $content->organisation_unit_id,
                $content->target_age_categories,
                $request->user()->id,
                $this->notificationTopic($content->type),
            );
        }

        return back()->with('success', 'Content saved successfully.');
    }

    public function update(Request $request, Content $content)
    {
        $this->authoriseUnit($request, $content->organisation_unit_id);
        $data = $this->validated($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);
        if ($redirect = $this->officialPublishingCheck($request, $data)) {
            return $redirect;
        }

        $data = $this->applyMedia($request, $data, $content);

        if (($data['title'] ?? null) !== $content->title) {
            $data['slug'] = $this->uniqueSlug($data['title'], $content->id);
        }
        if (($data['status'] ?? null) === 'published' && ! $content->published_at) {
            $data['published_at'] = now();
        }

        $content->update($data);

        if ($content->status === 'published') {
            $this->updates->notifyYouth(
                'Updated '.str_replace('_', ' ', $content->type).': '.$content->title,
                $content->summary ?: 'Published content has been updated. Open the platform to view the latest information.',
                route('public.news.show', $content),
                $content->organisation_unit_id,
                $content->target_age_categories,
                $request->user()->id,
                $this->notificationTopic($content->type),
            );
        }

        return back()->with('success', 'Content updated successfully.');
    }

    /**
     * Publishing official Church communication needs a fresh OTP or passkey
     * check (concept 8.4, module 5).
     *
     * @param  array<string, mixed>  $data
     */
    private function officialPublishingCheck(Request $request, array $data): ?\Illuminate\Http\RedirectResponse
    {
        if (empty($data['is_official']) || ($data['status'] ?? null) !== 'published') {
            return null;
        }

        return app(\App\Services\Auth\IdentityConfirmation::class)->stepUpRedirect($request);
    }

    public function destroy(Request $request, Content $content)
    {
        $this->authoriseUnit($request, $content->organisation_unit_id);
        $content->delete(); // the model removes its uploaded files
        return back()->with('success', 'Content deleted.');
    }

    /**
     * Store uploaded image/video files, drop ones marked for removal, and delete files that were
     * replaced. Form-only keys are removed from the returned data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyMedia(Request $request, array $data, ?Content $content = null): array
    {
        $disk = Storage::disk(Content::MEDIA_DISK);
        $media = [
            'featured_image' => ['file' => 'image_file', 'remove' => 'remove_image', 'folder' => 'content/images'],
            'video_path' => ['file' => 'video_file', 'remove' => 'remove_video', 'folder' => 'content/videos'],
        ];

        foreach ($media as $column => $field) {
            $old = $content?->{$column};
            if ($request->hasFile($field['file'])) {
                $file = $request->file($field['file']);
                // Photos are compressed to fit the stored limit; videos are kept as uploaded.
                $data[$column] = $column === 'featured_image'
                    ? ImageCompressor::store($file, $field['folder'], Content::MEDIA_DISK, Content::IMAGE_MAX_KB)
                    : $file->store($field['folder'], Content::MEDIA_DISK);
            } elseif ($request->boolean($field['remove'])) {
                $data[$column] = null;
            }
            if ($old && array_key_exists($column, $data) && $data[$column] !== $old) {
                $disk->delete($old);
            }
            unset($data[$field['file']], $data[$field['remove']]);
        }

        $data['external_url'] = trim((string) ($data['external_url'] ?? '')) ?: null;
        foreach (['action_url', 'action_label'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = trim((string) $data[$field]) ?: null;
            }
        }

        return $data;
    }

    /** Which notification preference a content type falls under; null for general news. */
    private function notificationTopic(?string $type): ?string
    {
        return match ($type) {
            'devotion', 'bible_study', 'resource' => 'discipleship',
            'opportunity', 'talent', 'youth_business', 'volunteering', 'community_transformation', 'advocacy', 'skills', 'entrepreneurship', 'career', 'scholarship' => 'opportunities',
            'mission' => 'missions',
            default => null,
        };
    }

    private function authoriseUnit(Request $request, mixed $unitId): void
    {
        $normalised = $unitId === null || $unitId === '' ? null : (int) $unitId;
        if (! $this->scope->canManage($request->user(), $normalised)) {
            abort(403);
        }
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'content';
        $slug = $base;
        $suffix = 2;
        while (Content::where('slug', $slug)->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }
        return $slug;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => 'required|in:news,announcement,devotion,bible_study,resource,opportunity,mission,talent,youth_business,volunteering,community_transformation,advocacy,pastoral_message,skills,entrepreneurship,career,scholarship',
            'title' => 'required|string|max:200',
            'summary' => 'nullable|string|max:500',
            'body' => 'nullable|string',
            // Any size a phone takes: the photo is compressed to IMAGE_MAX_KB when stored.
            'image_file' => 'nullable|file|mimes:'.Content::IMAGE_MIMES.'|max:'.ImageCompressor::UPLOAD_MAX_KB,
            'video_file' => 'nullable|file|mimes:'.Content::VIDEO_MIMES.'|max:'.Content::VIDEO_MAX_KB,
            'external_url' => 'nullable|url:http,https|max:2048',
            'action_url' => 'nullable|url:http,https|max:2048',
            'action_label' => 'nullable|string|max:40',
            'remove_image' => 'sometimes|boolean',
            'remove_video' => 'sometimes|boolean',
            'organisation_unit_id' => 'nullable|exists:organisation_units,id',
            'target_age_categories' => 'nullable|array',
            'target_age_categories.*' => 'in:teen,youth,young_adult',
            'status' => 'required|in:draft,pending,published,archived',
            'is_official' => 'boolean',
            'talent_area' => 'nullable|in:'.implode(',', array_keys(Content::TALENT_AREAS)),
        ]);
    }
}

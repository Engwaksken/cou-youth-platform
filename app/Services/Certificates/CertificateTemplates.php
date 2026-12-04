<?php

declare(strict_types=1);

namespace App\Services\Certificates;

use App\Models\SiteSetting;
use App\Services\Branding\BrandingService;
use Illuminate\Support\Facades\Storage;

/**
 * The wording, signatures and colours admins set for each kind of certificate
 * (Admin > Certificate Templates). Every certificate is drawn from these.
 */
final class CertificateTemplates
{
    public const TYPES = [
        'course' => 'Course completion',
        'event' => 'Event attendance',
        'leadership' => 'Leadership Academy',
    ];

    /** Words admins may put in the message; each is replaced on the certificate. */
    public const PLACEHOLDERS = [
        '{name}' => 'Member\'s name',
        '{title}' => 'Course, event or track',
        '{date}' => 'Date issued',
        '{number}' => 'Certificate number',
    ];

    public const FIELDS = [
        'heading', 'organisation', 'intro', 'achievement', 'message',
        'signatory_1_name', 'signatory_1_title', 'signatory_2_name', 'signatory_2_title',
        'accent_color', 'border_color', 'footer', 'show_logo',
    ];

    public function __construct(private readonly BrandingService $branding) {}

    /** @return array<string, mixed> the saved template for a type, filled in with defaults */
    public function get(string $type): array
    {
        $type = array_key_exists($type, self::TYPES) ? $type : 'course';
        $saved = json_decode((string) SiteSetting::get($this->key($type), ''), true);

        return array_merge($this->defaults($type), is_array($saved) ? array_intersect_key($saved, array_flip(self::FIELDS)) : []);
    }

    /** @param array<string, mixed> $values */
    public function save(string $type, array $values): void
    {
        $clean = [];
        foreach (self::FIELDS as $field) {
            $value = $values[$field] ?? null;
            $clean[$field] = $field === 'show_logo' ? (bool) $value : trim((string) $value);
        }

        SiteSetting::set($this->key($type), json_encode($clean, JSON_UNESCAPED_UNICODE));
    }

    public function reset(string $type): void
    {
        SiteSetting::set($this->key($type), null);
    }

    /** @return array<string, mixed> */
    public function defaults(string $type): array
    {
        $organisation = (string) (SiteSetting::get('system_name') ?: 'Church of Uganda Youth Ministry');

        return [
            'heading' => match ($type) {
                'event' => 'Certificate of Attendance',
                'leadership' => 'Certificate of Leadership',
                default => 'Certificate of Completion',
            },
            'organisation' => $type === 'leadership' ? $organisation.' · Leadership Academy' : $organisation,
            'intro' => 'This certifies that',
            'achievement' => match ($type) {
                'event' => 'attended',
                'leadership' => 'has completed the leadership track',
                default => 'has successfully completed the course',
            },
            'message' => '',
            'signatory_1_name' => '',
            'signatory_1_title' => $type === 'leadership' ? 'Signed off by' : 'Youth Coordinator',
            'signatory_2_name' => '',
            'signatory_2_title' => '',
            'accent_color' => '#4b2e83',
            'border_color' => '#c9a227',
            'footer' => '',
            'show_logo' => true,
        ];
    }

    /** Fills the placeholders in admin-written text. */
    public function fill(string $text, array $values): string
    {
        return strtr($text, [
            '{name}' => (string) ($values['name'] ?? ''),
            '{title}' => (string) ($values['title'] ?? ''),
            '{date}' => (string) ($values['date'] ?? ''),
            '{number}' => (string) ($values['number'] ?? ''),
        ]);
    }

    /** The site logo as a data URI, so it also shows in PDFs; null when there is none. */
    public function logoDataUri(): ?string
    {
        $path = $this->branding->logoPath();
        if (! $path || str_ends_with(strtolower($path), '.svg')) {
            return null;
        }

        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($path) || $disk->size($path) > 1_500_000) {
                return null;
            }

            return 'data:'.($disk->mimeType($path) ?: 'image/png').';base64,'.base64_encode((string) $disk->get($path));
        } catch (\Throwable) {
            return null;
        }
    }

    private function key(string $type): string
    {
        return 'certificate_template.'.$type;
    }
}

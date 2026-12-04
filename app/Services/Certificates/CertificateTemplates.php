<?php

declare(strict_types=1);

namespace App\Services\Certificates;

use App\Models\CertificateDesign;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Branding\BrandingService;
use Illuminate\Support\Facades\Schema;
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
        // A person asked to sign (their own signature is used) and/or a signature image an admin uploaded.
        'signatory_1_user_id', 'signatory_2_user_id', 'signatory_1_signature', 'signatory_2_signature',
    ];

    public const SLOTS = [1, 2];

    public function __construct(private readonly BrandingService $branding, private readonly CertificateArtwork $artwork) {}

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
            $clean[$field] = match (true) {
                $field === 'show_logo' => (bool) $value,
                str_ends_with($field, '_user_id') => $value ? (int) $value : null,
                default => trim((string) $value),
            };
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
            'signatory_1_user_id' => null,
            'signatory_2_user_id' => null,
            'signatory_1_signature' => '',
            'signatory_2_signature' => '',
        ];
    }

    /**
     * The signature lines to print: name, title and signature image for each line in use.
     * A person asked to sign gives their name (unless one is typed) and their own signature;
     * until they add it, the signature an admin uploaded for that line is used.
     *
     * @param  array<int, string|null>  $signatureOverrides  line => data URI, for previews of unsaved uploads
     * @return list<array{name: string, title: string, signature: ?string}>
     */
    public function signatories(array $template, ?string $fallbackSigner = null, array $signatureOverrides = []): array
    {
        $userIds = array_filter([$template['signatory_1_user_id'] ?? null, $template['signatory_2_user_id'] ?? null]);
        $people = $userIds && Schema::hasColumn('users', 'signature_path')
            ? User::query()->whereIn('id', $userIds)->get(['id', 'name', 'signature_path'])->keyBy('id')
            : collect();

        $lines = [];
        foreach (self::SLOTS as $slot) {
            $person = $people->get((int) ($template["signatory_{$slot}_user_id"] ?? 0));
            $name = trim((string) ($template["signatory_{$slot}_name"] ?? '')) ?: (string) ($person?->name ?? '');
            if ($slot === 1 && $name === '') {
                $name = (string) $fallbackSigner;
            }
            $title = trim((string) ($template["signatory_{$slot}_title"] ?? ''));
            $signature = $signatureOverrides[$slot] ?? null;
            $signature ??= $this->artwork->dataUri($person?->signature_path) ?? $this->artwork->dataUri(($template["signatory_{$slot}_signature"] ?? '') ?: null);

            if ($name !== '' || $title !== '' || $signature) {
                $lines[] = ['name' => $name, 'title' => $title, 'signature' => $signature];
            }
        }

        return $lines;
    }

    /**
     * Lines that name a person who has not added their signature yet.
     *
     * @return list<array{slot: int, user: User}>
     */
    public function waitingForSignature(string $type): array
    {
        if (! Schema::hasColumn('users', 'signature_path')) {
            return [];
        }

        $template = $this->get($type);
        $waiting = [];
        foreach (self::SLOTS as $slot) {
            $user = ($id = $template["signatory_{$slot}_user_id"] ?? null) ? User::query()->find($id) : null;
            if ($user && ! $user->signature_path) {
                $waiting[] = ['slot' => $slot, 'user' => $user];
            }
        }

        return $waiting;
    }

    /**
     * The certificates a person is asked to sign.
     *
     * @return list<array{type: string, label: string, slot: int}>
     */
    public function assignmentsFor(int $userId): array
    {
        $found = [];
        foreach (self::TYPES as $type => $label) {
            $template = $this->get($type);
            foreach (self::SLOTS as $slot) {
                if ((int) ($template["signatory_{$slot}_user_id"] ?? 0) === $userId) {
                    $found[] = ['type' => $type, 'label' => $label, 'slot' => $slot];
                }
            }
        }

        return $found;
    }

    /** The uploaded design in use for a type, or null for the standard design. */
    public function activeDesign(string $type): ?CertificateDesign
    {
        if (! Schema::hasTable('certificate_designs')) {
            return null;
        }

        return CertificateDesign::query()->where('type', $type)->where('is_active', true)->latest('updated_at')->first();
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

    /** The site (COU Youth) logo as a data URI, so it also shows in PDFs; null when there is none. */
    public function logoDataUri(): ?string
    {
        return $this->imageDataUri($this->branding->logoPath());
    }

    /** The Church of Uganda logo from Settings > Branding as a data URI; null when there is none. */
    public function couLogoDataUri(): ?string
    {
        return $this->imageDataUri($this->branding->couLogoPath());
    }

    private function imageDataUri(?string $path): ?string
    {
        // DomPDF cannot draw SVG reliably, so SVG logos are left off certificates.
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

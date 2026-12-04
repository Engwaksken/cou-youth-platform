<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A finished certificate design an admin uploaded (for example made in Canva). When it is
 * active for its type, certificates are printed over it instead of the standard frame.
 */
class CertificateDesign extends Model
{
    public const DEFAULT_SETTINGS = [
        // Distance from the top of the page to the first printed line, in millimetres.
        'content_top' => 55,
        'text_color' => '#1f2937',
        // Print the template's heading, organisation line and logo too (off when the design already has them).
        'show_heading' => false,
    ];

    protected $fillable = ['type', 'name', 'image_path', 'is_active', 'settings', 'uploaded_by'];

    protected $casts = ['is_active' => 'boolean', 'settings' => 'array'];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return array{content_top: int, text_color: string, show_heading: bool} */
    public function layout(): array
    {
        $settings = array_merge(self::DEFAULT_SETTINGS, (array) $this->settings);

        return [
            'content_top' => max(5, min(120, (int) $settings['content_top'])),
            'text_color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $settings['text_color']) ? (string) $settings['text_color'] : '#1f2937',
            'show_heading' => (bool) $settings['show_heading'],
        ];
    }
}

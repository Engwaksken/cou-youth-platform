<?php

declare(strict_types=1);

namespace App\Services\Safeguarding;

/**
 * Flags prayer requests that mention possible harm so pastoral and safeguarding
 * staff review them first. Shared by the web form and the API so both channels
 * apply the same screen. A match only raises a review flag; it never blocks a request.
 */
final class PrayerSafeguardingScreen
{
    /** @var list<string> */
    // Stems on purpose: "abus" catches abuse, abused, abusing and abusive. A false
    // positive only costs a pastoral review, while a miss can cost far more.
    private const KEYWORDS = [
        'abus',
        'suicid',
        'kill myself',
        'end my life',
        'self harm',
        'self-harm',
        'hurt myself',
        'hurting myself',
        'cutting myself',
        'violen',
        'beaten',
        'beating me',
        'rape',
        'molest',
        'defile',
        'touched me',
    ];

    public function requiresReview(string ...$texts): bool
    {
        $text = mb_strtolower(implode(' ', $texts));

        foreach (self::KEYWORDS as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }
}

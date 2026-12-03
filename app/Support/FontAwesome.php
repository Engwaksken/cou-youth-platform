<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Turns an icon saved by an admin into the classes Font Awesome 6 needs.
 *
 * Admin forms save just the icon name ("fa-book-bible" or "book-bible"),
 * but an <i> only draws when it also has a style class ("fas"). Values
 * that already carry one ("fab fa-youtube", "fa-solid fa-cross") are kept.
 */
final class FontAwesome
{
    private const STYLES = ['fas', 'far', 'fab', 'fal', 'fat', 'fad', 'fa-solid', 'fa-regular', 'fa-brands', 'fa-light', 'fa-thin', 'fa-duotone'];

    public static function classes(?string $value, string $default = 'fa-book-bible'): string
    {
        $classes = self::clean($value);
        if ($classes === []) {
            $classes = self::clean($default);
        }

        $hasStyle = array_intersect($classes, self::STYLES) !== [];
        $classes = array_map(
            // A bare "book-bible" becomes "fa-book-bible".
            fn (string $class): string => in_array($class, self::STYLES, true) || str_starts_with($class, 'fa-') ? $class : 'fa-'.$class,
            $classes,
        );

        return implode(' ', $hasStyle ? $classes : ['fas', ...$classes]);
    }

    /** @return list<string> */
    private static function clean(?string $value): array
    {
        // Only letters, digits and dashes: the value goes into a class attribute.
        $words = preg_split('/\s+/', strtolower(trim((string) $value))) ?: [];

        return array_values(array_filter($words, fn (string $word): bool => preg_match('/^[a-z0-9-]+$/', $word) === 1 && $word !== 'fa'));
    }
}

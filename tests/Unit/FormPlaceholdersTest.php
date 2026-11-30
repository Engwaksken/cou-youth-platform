<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Every text-like field in the views shows a placeholder hint. */
final class FormPlaceholdersTest extends TestCase
{
    /** Input types that never show a placeholder. */
    private const NO_PLACEHOLDER_TYPES = ['hidden', 'checkbox', 'radio', 'submit', 'button', 'file', 'color', 'range', 'image', 'reset', 'date', 'datetime-local', 'time', 'month', 'week'];

    public function test_every_text_field_has_a_placeholder(): void
    {
        $views = dirname(__DIR__, 2).'/resources/views';
        $missing = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            // Attribute values may contain "->" or "=>", so match quoted strings and arrows as units.
            preg_match_all('/<(input|textarea)\b((?:->|=>|[^>"\']|"[^"]*"|\'[^\']*\')*)>/', $source, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($tags as $tag) {
                [$attrs, $offset] = $tag[2];
                $type = preg_match('/\btype="([^"]+)"/', $attrs, $m) ? $m[1] : 'text';
                if (($tag[1][0] === 'input' && in_array($type, self::NO_PLACEHOLDER_TYPES, true))
                    || preg_match('/\bplaceholder=/', $attrs)
                    || preg_match('/\breadonly\b/', $attrs)) {
                    continue;
                }
                $line = substr_count(substr($source, 0, $offset), "\n") + 1;
                $missing[] = substr($file->getPathname(), strlen($views) + 1).':'.$line;
            }
        }

        $this->assertSame([], $missing, 'Fields without a placeholder');
    }
}

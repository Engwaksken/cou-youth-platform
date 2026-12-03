<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PageText as PageTextModel;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * Editable wording for the public pages.
 *
 * Defaults live in config/page_content.php; super admins override them from
 * Admin > Page Content. Views print a value with @pageText('home.hero_title').
 * Registered as a scoped binding, so overrides are loaded once per request.
 */
final class PageText
{
    /** @var array<string, array<string, string>> */
    private array $loaded = [];

    /** @return array<string, array{label: string, fields: array<string, array{label: string, type?: string, default: string, group?: string}>}> */
    public static function pages(): array
    {
        return config('page_content.pages', []);
    }

    /** @return array{label: string, type: string, default: string, group?: string} */
    public static function field(string $page, string $key): array
    {
        $field = self::pages()[$page]['fields'][$key] ?? null;
        if ($field === null) {
            throw new InvalidArgumentException("Unknown page text [{$page}.{$key}].");
        }

        return $field + ['type' => 'text', 'default' => ''];
    }

    public static function get(string $path): string
    {
        [$page, $key] = self::split($path);
        $field = self::field($page, $key);

        return app(self::class)->overrides($page)[$key] ?? $field['default'];
    }

    /** Escaped output; multi-line fields keep their line breaks. */
    public static function render(string $path): HtmlString
    {
        [$page, $key] = self::split($path);
        $value = e(self::get($path));

        return new HtmlString(self::field($page, $key)['type'] === 'textarea' ? nl2br($value, false) : $value);
    }

    /** Longest value an admin may save for a field. Long-form fields set their own "max". */
    public static function maxLength(array $field): int
    {
        return (int) ($field['max'] ?? (($field['type'] ?? 'text') === 'textarea' ? 2000 : 255));
    }

    /**
     * Longer text an admin can format with a few HTML tags: <p>, <br>,
     * <strong>, <em>, <u>, <ul>, <ol>, <li>, <h3>, <h4> and <a href>.
     * Any other tag is removed (its text is kept; scripts and the like are
     * dropped whole) and attributes other than a safe link address are
     * stripped. Text without any tags still works: a blank line starts a
     * new paragraph.
     *
     * $placeholders maps "{name}" tokens in the text to trusted HTML, such as
     * a link the text should contain wherever the admin puts the token.
     *
     * @param  array<string, string|HtmlString>  $placeholders
     */
    public static function rich(string $path, array $placeholders = []): HtmlString
    {
        $text = str_replace("\r\n", "\n", trim(self::get($path)));
        $tokens = [];
        foreach ($placeholders as $name => $html) {
            $tokens['{'.$name.'}'] = (string) $html;
        }

        $html = preg_match('/<\s*\/?\s*[a-z][a-z0-9]*[^>]*>/i', $text)
            ? self::cleanHtml($text)
            : self::plainParagraphs($text);

        return new HtmlString(strtr($html, $tokens));
    }

    /** Tags kept by rich(); the value lists the attributes each may keep. */
    private const RICH_TAGS = [
        'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [],
        'ul' => [], 'ol' => [], 'li' => [], 'h3' => [], 'h4' => [], 'a' => ['href'],
    ];

    /** Removed together with everything inside them. */
    private const RICH_DROP = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'form', 'textarea', 'select', 'button', 'head', 'title'];

    private static function cleanHtml(string $text): string
    {
        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div>'.$text.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = null;
        foreach ($document->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->tagName === 'div') {
                $root = $node;
            }
        }

        return $root ? self::renderChildren($root) : e($text);
    }

    private static function renderChildren(\DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= self::renderNode($child);
        }

        return $html;
    }

    private static function renderNode(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return e($node->textContent);
        }
        if (! $node instanceof \DOMElement) {
            return '';
        }

        $tag = strtolower($node->tagName);
        if (in_array($tag, self::RICH_DROP, true)) {
            return '';
        }
        if (! array_key_exists($tag, self::RICH_TAGS)) {
            return self::renderChildren($node);
        }
        if ($tag === 'br') {
            return '<br>';
        }

        $attributes = '';
        if ($tag === 'a') {
            $href = trim($node->getAttribute('href'));
            $safe = preg_match('#^(https?://|mailto:|tel:|/(?!/)|\#)#i', $href) === 1;
            if (! $safe) {
                return self::renderChildren($node);
            }
            $attributes = ' href="'.e($href).'"';
            if (preg_match('#^https?://#i', $href)) {
                $attributes .= ' rel="noopener noreferrer"';
            }
        }

        return '<'.$tag.$attributes.'>'.self::renderChildren($node).'</'.$tag.'>';
    }

    /**
     * Text without tags: blank lines separate paragraphs. Older saved text
     * used "- " for bullet points and **stars** for bold; that still shows
     * correctly until it is edited.
     */
    private static function plainParagraphs(string $text): string
    {
        $inline = static fn (string $line): string => (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($line));

        $html = '';
        foreach (preg_split("/\n\s*\n/", $text) ?: [] as $block) {
            $paragraph = [];
            $items = [];
            $flush = static function () use (&$html, &$paragraph, &$items): void {
                if ($paragraph !== []) {
                    $html .= '<p>'.implode('<br>', $paragraph).'</p>';
                    $paragraph = [];
                }
                if ($items !== []) {
                    $html .= '<ul>'.implode('', array_map(fn (string $item): string => '<li>'.$item.'</li>', $items)).'</ul>';
                    $items = [];
                }
            };

            foreach (explode("\n", $block) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (str_starts_with($line, '- ')) {
                    if ($paragraph !== []) {
                        $flush();
                    }
                    $items[] = $inline(ltrim(substr($line, 2)));
                } else {
                    if ($items !== []) {
                        $flush();
                    }
                    $paragraph[] = $inline($line);
                }
            }
            $flush();
        }

        return $html;
    }

    /** @return array<string, string> */
    public function overrides(string $page): array
    {
        if (! array_key_exists($page, $this->loaded)) {
            try {
                $this->loaded[$page] = Schema::hasTable('page_texts')
                    ? PageTextModel::query()->where('page', $page)->pluck('value', 'key')->all()
                    : [];
            } catch (\Throwable) {
                $this->loaded[$page] = [];
            }
        }

        return $this->loaded[$page];
    }

    public function forget(string $page): void
    {
        unset($this->loaded[$page]);
    }

    /** @return array{0: string, 1: string} */
    private static function split(string $path): array
    {
        $parts = explode('.', $path, 2);
        if (count($parts) !== 2) {
            throw new InvalidArgumentException("Page text path [{$path}] must look like page.key.");
        }

        return $parts;
    }
}

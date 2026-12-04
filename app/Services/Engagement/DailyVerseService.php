<?php

declare(strict_types=1);

namespace App\Services\Engagement;

use App\Models\DailyVerse;
use App\Models\SiteSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The Daily Bible Verse: on or off, in the translation the admins chose,
 * shown on the places they ticked.
 *
 * Today's verse, in order: a verse scheduled for today in the chosen
 * translation; else the chosen translation's unscheduled verses in rotation;
 * else the built-in list (World English Bible), so there is always a verse.
 */
final class DailyVerseService
{
    public const PLACES = [
        'portal' => 'Youth portal home',
        'website' => 'Website home page',
        'app' => 'Mobile app home',
    ];

    public function settings(): array
    {
        $places = json_decode((string) SiteSetting::get('daily_verse_places', ''), true);

        return [
            'enabled' => SiteSetting::get('daily_verse_enabled', '1') === '1',
            'translation' => array_key_exists((string) SiteSetting::get('daily_verse_translation'), DailyVerse::TRANSLATIONS)
                ? (string) SiteSetting::get('daily_verse_translation')
                : DailyVerse::BUILT_IN,
            'places' => is_array($places) ? array_values(array_intersect($places, array_keys(self::PLACES))) : array_keys(self::PLACES),
        ];
    }

    public function saveSettings(bool $enabled, string $translation, array $places): void
    {
        SiteSetting::set('daily_verse_enabled', $enabled ? '1' : '0');
        SiteSetting::set('daily_verse_translation', $translation);
        SiteSetting::set('daily_verse_places', json_encode(array_values(array_intersect($places, array_keys(self::PLACES)))));
    }

    /** Whether the verse shows on a place, e.g. "website". */
    public function showsOn(string $place): bool
    {
        $settings = $this->settings();

        return $settings['enabled'] && in_array($place, $settings['places'], true);
    }

    /** @return array{ref:string,text:string,translation:string,translation_code:string}|null */
    public function forPlace(string $place, ?CarbonImmutable $day = null): ?array
    {
        return $this->showsOn($place) ? $this->today($day) : null;
    }

    /** @return array{ref:string,text:string,translation:string,translation_code:string}|null */
    public function today(?CarbonImmutable $day = null): ?array
    {
        $day ??= app(DailyEngagementService::class)->today();
        $translation = $this->settings()['translation'];

        if (Schema::hasTable('daily_verses')) {
            $scheduled = DailyVerse::query()->where('is_active', true)->where('translation', $translation)
                ->whereDate('show_on', $day->toDateString())->latest('id')->first();
            if ($scheduled) return $this->format($scheduled->reference, $scheduled->text, $translation);

            $pool = DailyVerse::query()->where('is_active', true)->where('translation', $translation)
                ->whereNull('show_on')->orderBy('id')->get(['reference', 'text']);
            if ($pool->isNotEmpty()) {
                $verse = $pool[$day->dayOfYear % $pool->count()];

                return $this->format($verse->reference, $verse->text, $translation);
            }
        }

        return $this->builtIn($day);
    }

    /** Whether the chosen translation has verses of its own yet. */
    public function usesBuiltIn(): bool
    {
        $translation = $this->settings()['translation'];

        return ! Schema::hasTable('daily_verses')
            || ! DailyVerse::query()->where('is_active', true)->where('translation', $translation)->exists();
    }

    /**
     * The verse text from bible-api.com, for public-domain translations only.
     */
    public function fetchText(string $reference, string $translation): ?string
    {
        $code = DailyVerse::TRANSLATIONS[$translation]['fetch'] ?? null;
        if (! $code) return null;

        try {
            $response = Http::timeout(8)->acceptJson()
                ->get('https://bible-api.com/'.rawurlencode(trim($reference)), ['translation' => $code]);
            if (! $response->successful()) return null;
            $text = trim(preg_replace('/\s+/u', ' ', (string) $response->json('text')));

            return $text === '' ? null : $text;
        } catch (Throwable) {
            return null;
        }
    }

    private function builtIn(CarbonImmutable $day): ?array
    {
        $verses = array_values(array_filter(
            (array) config('cou_youth.daily_verses', []),
            fn ($verse): bool => is_array($verse) && ! empty($verse['ref']) && ! empty($verse['text']),
        ));
        if ($verses === []) return null;
        $verse = $verses[$day->dayOfYear % count($verses)];

        return $this->format((string) $verse['ref'], (string) $verse['text'], DailyVerse::BUILT_IN);
    }

    private function format(string $ref, string $text, string $code): array
    {
        return ['ref' => $ref, 'text' => $text, 'translation' => $code, 'translation_code' => $code, 'translation_label' => DailyVerse::labelFor($code)];
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyVerse extends Model
{
    /**
     * Bible translations admins can pick. "fetch" is the bible-api.com code for
     * public-domain translations whose text can be filled in from a reference;
     * the others are under copyright, so admins type or paste the text.
     */
    public const TRANSLATIONS = [
        'KJV' => ['label' => 'King James Version (KJV)', 'fetch' => 'kjv'],
        'NKJV' => ['label' => 'New King James Version (NKJV)', 'fetch' => null],
        'NIV' => ['label' => 'New International Version (NIV)', 'fetch' => null],
        'GNT' => ['label' => 'Good News Translation (GNT)', 'fetch' => null],
        'ESV' => ['label' => 'English Standard Version (ESV)', 'fetch' => null],
        'NLT' => ['label' => 'New Living Translation (NLT)', 'fetch' => null],
        'RSV' => ['label' => 'Revised Standard Version (RSV)', 'fetch' => null],
        'NRSV' => ['label' => 'New Revised Standard Version (NRSV)', 'fetch' => null],
        'AMP' => ['label' => 'Amplified Bible (AMP)', 'fetch' => null],
        'WEBBE' => ['label' => 'World English Bible, British Edition (WEBBE)', 'fetch' => 'webbe'],
        'WEB' => ['label' => 'World English Bible (WEB)', 'fetch' => 'web'],
        'LUG' => ['label' => 'Luganda Bible', 'fetch' => null],
        'RNY' => ['label' => 'Runyankore-Rukiga Bible', 'fetch' => null],
    ];

    /** The translation of the built-in verse list in config/cou_youth.php. */
    public const BUILT_IN = 'WEBBE';

    protected $guarded = [];

    protected $casts = [
        'show_on' => 'date',
        'is_active' => 'boolean',
    ];

    public static function labelFor(?string $code): string
    {
        return self::TRANSLATIONS[$code]['label'] ?? (string) $code;
    }

    public static function canFetch(?string $code): bool
    {
        return ! empty(self::TRANSLATIONS[$code]['fetch']);
    }
}

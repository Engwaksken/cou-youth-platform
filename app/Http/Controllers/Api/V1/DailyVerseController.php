<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Engagement\DailyVerseService;
use Illuminate\Http\JsonResponse;

/** Today's Bible verse for the app, when admins show it there. */
final class DailyVerseController extends Controller
{
    public function __invoke(DailyVerseService $verses): JsonResponse
    {
        $verse = $verses->forPlace('app');

        return response()->json([
            'enabled' => $verse !== null,
            'verse' => $verse,
        ])->header('Cache-Control', 'public, max-age=900');
    }
}

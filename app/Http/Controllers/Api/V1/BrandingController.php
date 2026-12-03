<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\Branding\BrandingService;
use Illuminate\Http\JsonResponse;

final class BrandingController extends Controller
{
    public function __invoke(BrandingService $branding): JsonResponse
    {
        return response()->json([
            'success' => true,
            // api_base_url: where the mobile app should send requests. Null means "keep the
            // address built into the app".
            'data' => $branding->data() + [
                'api_base_url' => SiteSetting::get('mobile_api_base_url') ?: null,
            ],
        ]);
    }
}

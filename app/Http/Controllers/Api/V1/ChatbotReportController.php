<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiAnswerReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lets members report a Youth Assistant answer for staff review. */
final class ChatbotReportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:3000'],
            'answer' => ['required', 'string', 'max:10000'],
            'reason' => ['required', Rule::in(array_keys(AiAnswerReport::REASONS))],
            'details' => ['nullable', 'string', 'max:500'],
        ]);

        AiAnswerReport::query()->create($data + [
            'user_id' => $request->user()?->id,
            'status' => 'open',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Thank you. The youth ministry team will review this answer.',
        ], 201);
    }
}

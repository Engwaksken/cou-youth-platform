<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Auth\PhoneNumber;
use App\Services\Auth\PhoneVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * POST /v1/auth/phone/request {phone}        -> SMS code sent
 * POST /v1/auth/phone/verify  {phone, code}  -> number verified
 *
 * Replacing an already verified number also needs the account password.
 */
final class PhoneVerificationController extends Controller
{
    public function __construct(private readonly PhoneVerification $verification) {}

    public function request(Request $request, PhoneNumber $phones): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'password' => ['nullable', 'string'],
        ]);
        $user = $request->user();

        if ($user->hasVerifiedPhone() && $phones->normalise($data['phone']) !== $user->phone
            && ! Hash::check((string) ($data['password'] ?? ''), (string) $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['Enter your password to change your verified number.'],
            ]);
        }

        $normalised = $this->verification->send($user, $data['phone']);

        return response()->json([
            'message' => 'Verification code sent by SMS.',
            'phone' => $normalised,
            'expires_in' => (int) config('cou_auth.otp.sms_minutes', 5) * 60,
            'resend_in' => (int) config('cou_auth.otp.resend_seconds', 60),
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'code' => ['required', 'digits:6'],
        ]);

        $this->verification->confirm($request->user(), $data['phone'], $data['code']);

        return response()->json([
            'message' => 'Mobile number verified.',
            'user' => $request->user()->fresh()->only(['id', 'name', 'email', 'phone', 'phone_verified_at']),
        ]);
    }
}

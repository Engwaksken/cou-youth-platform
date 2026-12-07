<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\VerificationService;
use App\Services\Auth\IdentityConfirmation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthRecoveryController extends Controller
{
    public function requestEmailVerification(Request $request, \App\Services\Auth\EmailVerification $emails)
    {
        abort_unless(in_array('email', (array) config('cou_auth.verification.channels', ['email', 'phone']), true), 404);
        $emails->send($request->user());

        return response()->json(['message' => 'Verification code sent.']);
    }

    public function verifyEmail(Request $request, \App\Services\Auth\EmailVerification $emails)
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $emails->confirm($request->user(), $data['code']);

        return response()->json(['message' => 'Email verified successfully.', 'verified' => true]);
    }

    public function requestPasswordReset(Request $request, VerificationService $verification)
    {
        $data = $request->validate(['email' => ['required', 'email', 'exists:users,email']], [
            'email.exists' => 'We could not find an account with this email address. Check it, or sign up.',
        ]);
        $verification->issue(User::query()->where('email', $data['email'])->firstOrFail(), 'password_reset');

        return response()->json(['message' => 'A reset code has been sent to '.$data['email'].'.']);
    }

    public function resetPassword(Request $request, VerificationService $verification)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        $user = User::query()->where('email', $data['email'])->firstOrFail();
        $verification->verify($user, 'password_reset', $data['code']);
        $user->update(['password' => Hash::make($data['password'])]);
        $user->tokens()->delete();

        return response()->json(['message' => 'Password reset successfully.']);
    }

    public function requestLoginOtp(Request $request, VerificationService $verification)
    {
        $data = $request->validate(['email' => ['required', 'email', 'exists:users,email']], [
            'email.exists' => 'We could not find an account with this email address. Check it, or sign up.',
        ]);
        $verification->issue(User::query()->where('email', $data['email'])->firstOrFail(), 'login_otp');

        return response()->json(['message' => 'A sign-in code has been sent to '.$data['email'].'.']);
    }

    public function verifyLoginOtp(Request $request, VerificationService $verification)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
        ]);

        $user = User::query()->where('email', $data['email'])->firstOrFail();

        // A one-time email code is a single factor, so leaders and admins sign in with password + second step.
        if (app(IdentityConfirmation::class)->twoFactorRequiredFor($user)) {
            throw ValidationException::withMessages([
                'email' => ['Administrator accounts sign in with a password and a second step.'],
            ]);
        }

        $verification->verify($user, 'login_otp', $data['code']);
        $user->tokens()->where('name', 'mobile')->delete();
        $token = $user->createToken('mobile')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }
}

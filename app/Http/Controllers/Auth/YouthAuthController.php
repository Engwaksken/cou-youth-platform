<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\GuardianConsent;
use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Auth\PhoneNumber;
use App\Services\Auth\RegistrationFollowUp;
use App\Services\Auth\VerificationService;
use App\Services\Safeguarding\AgeCategoryService;
use App\Support\ChurchOfUgandaDioceses;
use App\Support\LocalChurches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class YouthAuthController extends Controller
{
    public function __construct(private readonly AgeCategoryService $ages) {}

    public function showLogin(): View
    {
        return view('auth.youth-login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            // Email address or verified mobile number.
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
        ]);

        $phone = app(PhoneNumber::class)->tryNormalise($credentials['email']);
        if ($phone !== null) {
            $credentials = ['phone' => $phone, 'password' => $credentials['password'], fn ($query) => $query->whereNotNull('phone_verified_at')];
        } elseif (! filter_var($credentials['email'], FILTER_VALIDATE_EMAIL)) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Enter your email address or verified mobile number.',
            ]);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'The provided credentials are incorrect.',
            ]);
        }

        $user = $request->user();

        if ($user && $user->hasCmsAccess()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Administrator accounts cannot sign in through the youth portal. Please use the Admin Login page.',
                ]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('youth.dashboard'));
    }

    public function showRegister(): View
    {
        return view('auth.youth-register', [
            'dioceses' => ChurchOfUgandaDioceses::options(),
            'churches' => LocalChurches::all(),
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            // A phone is only required when SMS is the sole way to verify an account.
            'phone' => [config('cou_auth.require_phone_verification') && (array) config('cou_auth.verification.channels') === ['phone'] ? 'required' : 'nullable', 'string', 'max:40'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'diocese_id' => ['required', 'integer', ChurchOfUgandaDioceses::existsRule()],
            'organisation_unit_id' => ['nullable', 'string', 'max:20'],
            'other_church_name' => ['nullable', 'string', 'max:190'],
            'school_institution' => ['nullable', 'string', 'max:255'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
            'guardian_relationship' => ['nullable', 'string', 'max:100'],
            'guardian_phone' => ['nullable', 'string', 'max:40'],
            'guardian_email' => ['nullable', 'email', 'max:190'],
            'guardian_confirmed' => ['nullable', 'boolean'],
        ], [], ['diocese_id' => 'diocese']);

        $church = LocalChurches::resolveChoice($data['organisation_unit_id'] ?? null, $data['other_church_name'] ?? null, (int) $data['diocese_id']);

        try {
            $category = $this->ages->resolve($data['date_of_birth']);
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['date_of_birth' => $exception->getMessage()]);
        }

        if ($this->ages->requiresGuardianConsent($category)) {
            validator($data, [
                'guardian_name' => ['required', 'string', 'max:150'],
                'guardian_relationship' => ['required', 'string', 'max:100'],
                'guardian_phone' => ['required', 'string', 'max:40'],
                'guardian_confirmed' => ['required', 'accepted'],
            ])->validate();
        }

        $phone = $this->checkPhones($data);

        $user = DB::transaction(function () use ($data, $category, $phone, $church): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $phone,
                'password' => Hash::make($data['password']),
            ]);

            YouthProfile::create([
                'user_id' => $user->id,
                'date_of_birth' => $data['date_of_birth'],
                'age_category' => $category,
                'diocese_id' => (int) $data['diocese_id'],
                'organisation_unit_id' => $church['organisation_unit_id'],
                'other_church_name' => $church['other_church_name'],
                'school_institution' => $data['school_institution'] ?? null,
                'interests' => [],
                'safeguarding_verified' => false,
            ]);

            if ($category === 'teen') {
                GuardianConsent::create([
                    'user_id' => $user->id,
                    'guardian_name' => $data['guardian_name'],
                    'relationship' => $data['guardian_relationship'],
                    'guardian_phone' => $data['guardian_phone'],
                    'guardian_email' => $data['guardian_email'] ?? null,
                    'status' => 'pending',
                    'consented_at' => now(),
                ]);
            }

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        $followUp = app(RegistrationFollowUp::class)->run($user, $phone);

        if ($followUp['code_channel'] === 'email') {
            $request->session()->put(AccountVerificationController::PENDING_KEY, ['channel' => 'email']);

            return redirect()->route('verify.show', ['method' => 'email'])
                ->with('success', 'Your youth account has been created. Enter the 6-digit code we emailed you to verify your account.');
        }

        if ($followUp['code_channel'] === 'phone') {
            $request->session()->put(AccountVerificationController::PENDING_KEY, ['channel' => 'phone', 'phone' => $followUp['phone']]);

            return redirect()->route('verify.show', ['method' => 'phone'])
                ->with('success', 'Your youth account has been created. Enter the 6-digit code we sent by SMS to verify your phone.');
        }

        return redirect()->route('youth.dashboard')->with('success', 'Your youth account has been created successfully.');
    }

    /**
     * Normalise the member's and guardian's numbers and make sure they differ.
     *
     * @param  array<string, mixed>  $data
     */
    private function checkPhones(array $data): ?string
    {
        $phones = app(PhoneNumber::class);
        $phone = filled($data['phone'] ?? null) ? $phones->normalise((string) $data['phone']) : null;

        if ($phone && filled($data['guardian_phone'] ?? null)) {
            $guardianPhone = $phones->normalise((string) $data['guardian_phone'], 'guardian_phone');
            if ($guardianPhone === $phone) {
                throw ValidationException::withMessages([
                    'guardian_phone' => ["Your parent or guardian's number must be different from your own."],
                ]);
            }
        }

        return $phone;
    }

    public function showForgot(): View
    {
        return view('auth.forgot-password');
    }

    public function requestReset(Request $request, VerificationService $verification): RedirectResponse
    {
        // Say so when no account has this email, rather than sending nothing.
        $data = $request->validate(['email' => ['required', 'email', 'exists:users,email']], [
            'email.exists' => 'We could not find an account with this email address. Check it, or sign up.',
        ]);
        $user = User::query()->where('email', $data['email'])->firstOrFail();
        $verification->issue($user, 'password_reset');

        return redirect()->route('password.reset.form', ['email' => $data['email']])
            ->with('success', 'A six-digit reset code has been sent to '.$data['email'].'.');
    }

    public function showReset(Request $request): View
    {
        return view('auth.reset-password', ['email' => (string) $request->query('email', '')]);
    }

    public function resetPassword(Request $request, VerificationService $verification): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        $user = User::query()->where('email', $data['email'])->first();
        if (! $user) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'The reset request could not be verified.']);
        }

        $verification->verify($user, 'password_reset', $data['code']);
        $user->update(['password' => Hash::make($data['password'])]);
        $user->tokens()->delete();

        return redirect()->route('login')->with('success', 'Password updated successfully. You can now sign in.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}

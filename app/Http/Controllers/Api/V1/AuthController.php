<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureCmsModuleAccess;
use App\Models\GuardianConsent;
use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Audit\AuditService;
use App\Services\Auth\ApiTwoFactor;
use App\Services\Auth\IdentityConfirmation;
use App\Services\Auth\PhoneNumber;
use App\Support\AssignableRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request, PhoneNumber $phones, ApiTwoFactor $twoFactor)
    {
        $data = $request->validate([
            // "email" also accepts a verified mobile number, e.g. 0772123456.
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $user = $this->findByLogin($data['email'], $phones);

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (app(IdentityConfirmation::class)->twoFactorRequiredFor($user)) {
            return response()->json($twoFactor->start($user, (string) ($data['device_name'] ?? 'mobile')), 202);
        }

        return response()->json($this->issueToken($user));
    }

    /** POST /v1/auth/two-factor/verify {challenge, code} */
    public function verifyTwoFactor(Request $request, ApiTwoFactor $twoFactor, AuditService $audit)
    {
        $data = $request->validate([
            'challenge' => ['required', 'string'],
            'code' => ['required', 'digits:6'],
        ]);

        [$user] = $twoFactor->complete($data['challenge'], $data['code']);
        $audit->log('two_factor.passed', 'identity', $user, null, ['method' => 'otp', 'channel' => 'api'], $user->id);

        return response()->json($this->issueToken($user));
    }

    /** POST /v1/auth/two-factor/resend {challenge} */
    public function resendTwoFactor(Request $request, ApiTwoFactor $twoFactor)
    {
        $data = $request->validate(['challenge' => ['required', 'string']]);
        $twoFactor->resend($data['challenge']);

        return response()->json(['message' => 'A new code has been sent.']);
    }

    private function findByLogin(string $login, PhoneNumber $phones): ?User
    {
        $phone = $phones->tryNormalise($login);

        if ($phone !== null) {
            return User::query()->where('phone', $phone)->whereNotNull('phone_verified_at')->first();
        }

        return User::query()->where('email', $login)->first();
    }

    /** @return array{token: string, user: array<string, mixed>} */
    private function issueToken(User $user): array
    {
        $user->tokens()->where('name', 'mobile')->delete();

        return [
            'token' => $user->createToken('mobile')->plainTextToken,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_verified' => $user->hasVerifiedPhone(),
                'email_verified' => $user->hasVerifiedEmailAddress(),
                'verified' => $user->hasVerifiedContact(),
            ],
            'account' => $this->account($user),
        ];
    }

    /**
     * What kind of account this is, so the app can show leader tools to admins.
     *
     * @return array{is_admin: bool, roles: list<array{role: string, label: string, unit: ?string}>, has_youth_profile: bool, can_view_youth_progress: bool, admin_url: ?string}
     */
    private function account(User $user): array
    {
        $isAdmin = $user->hasCmsAccess();
        $roles = $user->organisationRoles()->where('is_active', true)->with('organisationUnit:id,name')->get();

        return [
            'is_admin' => $isAdmin,
            'roles' => $roles->map(fn ($assignment): array => [
                'role' => (string) $assignment->role,
                'label' => AssignableRoles::label((string) $assignment->role),
                'unit' => $assignment->organisationUnit?->name,
            ])->values()->all(),
            'has_youth_profile' => $user->youthProfile()->exists(),
            'can_view_youth_progress' => $isAdmin && app(EnsureCmsModuleAccess::class)->allows($user, 'admin.youth-progress.index'),
            'admin_url' => $isAdmin ? route('admin.dashboard') : null,
        ];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Signed out successfully.',
        ]);
    }

    public function me(Request $request)
    {
        return $this->profileResponse($request);
    }

    public function updateProfile(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:190',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'school_institution' => ['nullable', 'string', 'max:190'],
            'profile_public' => ['nullable', 'boolean'],
            'profile_photo_base64' => ['nullable', 'string', 'max:7000000'],
            'profile_photo_name' => ['nullable', 'string', 'max:160'],
        ]);

        $user->fill(array_filter([
            'name' => $data['name'] ?? null,
            'email' => $data['email'] ?? null,
        ], static fn ($value) => $value !== null));
        $user->save();

        $profile = YouthProfile::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['profile_public' => false],
        );

        if (array_key_exists('school_institution', $data)) {
            $profile->school_institution = $data['school_institution'];
        }

        if (array_key_exists('profile_public', $data)) {
            $profile->profile_public = (bool) $data['profile_public'];
        }

        if (! empty($data['profile_photo_base64'])) {
            $photoData = $data['profile_photo_base64'];
            if (str_contains($photoData, ',')) {
                [, $photoData] = explode(',', $photoData, 2);
            }

            $binary = base64_decode($photoData, true);
            if ($binary === false || strlen($binary) > 4 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'profile_photo_base64' => ['Please choose an image smaller than 4 MB.'],
                ]);
            }

            $extension = strtolower(pathinfo((string) ($data['profile_photo_name'] ?? ''), PATHINFO_EXTENSION));
            if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $extension = 'jpg';
            }

            if ($profile->profile_photo) {
                Storage::disk('public')->delete($profile->profile_photo);
            }

            $path = 'profiles/'.$user->id.'/avatar-'.now()->format('YmdHis').'.'.$extension;
            Storage::disk('public')->put($path, $binary);
            $profile->profile_photo = $path;
        }

        $profile->save();

        return $this->profileResponse($request, 'Profile updated successfully.');
    }

    private function profileResponse(Request $request, ?string $message = null)
    {
        $profile = YouthProfile::query()
            ->where('user_id', $request->user()->id)
            ->first();

        $guardianConsent = GuardianConsent::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->first();

        $response = [
            'user' => $request->user()->fresh(),
            'youth_profile' => $profile,
            'verification' => [
                'phone_verified' => $request->user()->hasVerifiedPhone(),
                'email_verified' => $request->user()->hasVerifiedEmailAddress(),
                'verified' => $request->user()->hasVerifiedContact(),
                'phone_verification_required' => (bool) config('cou_auth.require_phone_verification'),
                'verification_channels' => config('cou_auth.verification.channels'),
                'default_channel' => config('cou_auth.verification.default_channel'),
                'biometric_devices' => $request->user()->deviceCredentials()->count(),
            ],
            'safeguarding' => [
                'guardian_consent_required' => $profile?->age_category === 'teen',
                'limited_mode' => (bool) config('cou_auth.require_guardian_consent') && $request->user()->needsGuardianConsent(),
                'guardian_consent_status' => $guardianConsent?->status,
                'guardian_consent_submitted_at' => $guardianConsent?->consented_at,
                'safeguarding_verified' => (bool) ($profile?->safeguarding_verified ?? false),
            ],
            'account' => $this->account($request->user()),
        ];

        if ($message !== null) {
            $response['message'] = $message;
        }

        return response()->json($response);
    }
}

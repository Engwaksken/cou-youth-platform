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
use App\Services\Safeguarding\AgeCategoryService;
use App\Support\AssignableRoles;
use App\Support\ChurchOfUgandaDioceses;
use App\Support\LocalChurches;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    public function updateProfile(Request $request, PhoneNumber $phones, AgeCategoryService $ages)
    {
        /** @var User $user */
        $user = $request->user();

        // Every field is optional so older app builds, which send only a few, keep working.
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:190',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'date_of_birth' => ['sometimes', 'required', 'date', 'before:today'],
            'diocese_id' => ['sometimes', 'nullable', 'integer', ChurchOfUgandaDioceses::existsRule()],
            'organisation_unit_id' => ['sometimes', 'nullable', 'integer', Rule::exists('organisation_units', 'id')->where('type', 'local_church')->where('is_active', true)],
            // A church that is not in the list, typed by the member.
            'other_church_name' => ['sometimes', 'nullable', 'string', 'max:190'],
            'school_institution' => ['nullable', 'string', 'max:190'],
            'interests' => ['sometimes', 'nullable'],
            'talents' => ['sometimes', 'nullable'],
            'skills' => ['sometimes', 'nullable'],
            'ministry_interests' => ['sometimes', 'nullable'],
            'profile_public' => ['nullable', 'boolean'],
            'profile_photo_base64' => ['nullable', 'string', 'max:7000000'],
            'profile_photo_name' => ['nullable', 'string', 'max:160'],
            'remove_photo' => ['nullable', 'boolean'],
        ], [], ['diocese_id' => 'diocese', 'organisation_unit_id' => 'local church', 'other_church_name' => 'church name']);

        $profile = YouthProfile::query()->firstOrNew(['user_id' => $user->id], ['profile_public' => false]);

        $profileFields = [];
        foreach (['interests', 'talents', 'skills', 'ministry_interests'] as $field) {
            if (array_key_exists($field, $data)) {
                $profileFields[$field] = $this->tagList($data[$field], $field);
            }
        }

        if (array_key_exists('date_of_birth', $data)) {
            try {
                $category = $ages->resolve((string) $data['date_of_birth']);
            } catch (\InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['date_of_birth' => [$exception->getMessage()]]);
            }

            if ($ages->requiresGuardianConsent($category)
                && ! GuardianConsent::query()->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages([
                    'date_of_birth' => ["Members under 18 need a parent or guardian's consent first. Send it from Profile → Guardian consent."],
                ]);
            }

            $profileFields['date_of_birth'] = $data['date_of_birth'];
            $profileFields['age_category'] = $category;
        }

        $dioceseId = array_key_exists('diocese_id', $data) ? $data['diocese_id'] : $profile->diocese_id;
        if (array_key_exists('diocese_id', $data)) {
            $profileFields['diocese_id'] = $data['diocese_id'];
        }
        $typedChurch = array_key_exists('other_church_name', $data) ? trim((string) $data['other_church_name']) : null;
        if ($typedChurch !== null && $typedChurch !== '' && ! empty($data['organisation_unit_id'])) {
            throw ValidationException::withMessages([
                'other_church_name' => ['Choose a church from the list or type its name, not both.'],
            ]);
        }
        if (array_key_exists('organisation_unit_id', $data)) {
            $profileFields['organisation_unit_id'] = $data['organisation_unit_id'];
            if ($data['organisation_unit_id'] !== null) {
                $profileFields['other_church_name'] = null;
            }
        } elseif (array_key_exists('diocese_id', $data) && (int) $data['diocese_id'] !== (int) $profile->diocese_id) {
            // A new diocese without a church: the old church belongs to the old diocese.
            $profileFields['organisation_unit_id'] = null;
            $profileFields['other_church_name'] = null;
        }
        if ($typedChurch !== null) {
            if ($typedChurch !== '') {
                // A typed church replaces a listed one.
                $profileFields['other_church_name'] = $typedChurch;
                $profileFields['organisation_unit_id'] = null;
            } elseif (empty($profileFields['organisation_unit_id'])) {
                $profileFields['other_church_name'] = null;
            }
        }
        $churchId = $profileFields['organisation_unit_id'] ?? null;
        if ($churchId !== null && ! LocalChurches::belongsTo((int) $churchId, (int) $dioceseId)) {
            throw ValidationException::withMessages([
                'organisation_unit_id' => ['Choose a local church in your selected diocese.'],
            ]);
        }

        if (array_key_exists('school_institution', $data)) {
            $profileFields['school_institution'] = $data['school_institution'];
        }
        if (array_key_exists('profile_public', $data)) {
            $profileFields['profile_public'] = (bool) $data['profile_public'];
        }

        $user->fill(array_filter([
            'name' => $data['name'] ?? null,
            'email' => $data['email'] ?? null,
        ], static fn ($value) => $value !== null));

        // A verified number changes only through SMS verification, as on the website.
        if (array_key_exists('phone', $data) && ! $user->hasVerifiedPhone()) {
            $user->phone = filled($data['phone']) ? $phones->normalise((string) $data['phone']) : null;
            $user->phone_verified_at = null;
        }

        $newPhoto = null;
        if (! empty($data['profile_photo_base64'])) {
            $newPhoto = $this->storeBase64Photo($user, (string) $data['profile_photo_base64'], (string) ($data['profile_photo_name'] ?? ''));
        }

        // Photos live on the user, like on the website. Older app builds stored
        // them on the youth profile, so that copy is cleared when a new one is set.
        $oldPhotos = array_filter([$user->profile_photo, $profile->profile_photo]);
        if ($newPhoto !== null || $request->boolean('remove_photo')) {
            $user->profile_photo = $newPhoto;
            if ($profile->exists) {
                $profileFields['profile_photo'] = null;
            }
        } else {
            $oldPhotos = [];
        }

        try {
            DB::transaction(function () use ($user, $profile, $profileFields): void {
                $user->save();
                // Staff accounts have no youth profile; saving only their account details must not create one.
                if ($profile->exists || $profileFields !== []) {
                    $profile->fill($profileFields)->save();
                }
            });
        } catch (\Throwable $exception) {
            if ($newPhoto !== null) {
                Storage::disk('public')->delete($newPhoto);
            }
            throw $exception;
        }

        foreach (array_unique($oldPhotos) as $old) {
            if ($old !== $newPhoto) {
                Storage::disk('public')->delete($old);
            }
        }

        return $this->profileResponse($request, 'Profile updated successfully.');
    }

    /** Dioceses for the profile and sign-up forms. */
    public function profileOptions()
    {
        return response()->json([
            'dioceses' => ChurchOfUgandaDioceses::options()->map(fn ($diocese) => [
                'id' => (int) $diocese->id,
                'name' => $diocese->name,
            ])->values(),
        ]);
    }

    /** Local churches in one diocese, with their parish to tell same-named churches apart. */
    public function profileChurches(Request $request)
    {
        $data = $request->validate(['diocese_id' => ['required', 'integer', ChurchOfUgandaDioceses::existsRule()]]);

        return response()->json([
            'data' => LocalChurches::inDiocese((int) $data['diocese_id'])->map(fn ($church) => [
                'id' => $church->id,
                'name' => $church->name,
                'parish' => $church->parish,
            ])->values(),
        ]);
    }

    /**
     * Interests, talents and the like arrive as a list or a comma-separated string.
     *
     * @return list<string>
     */
    private function tagList(mixed $value, string $field): array
    {
        $items = is_array($value) ? $value : explode(',', (string) ($value ?? ''));
        $tags = collect($items)
            ->map(fn ($item) => is_scalar($item) ? trim((string) $item) : '')
            ->filter()
            ->unique(fn (string $tag) => mb_strtolower($tag))
            ->values();

        if ($tags->count() > 30 || $tags->contains(fn (string $tag) => mb_strlen($tag) > 80)) {
            throw ValidationException::withMessages([
                $field => ['Use up to 30 short entries of 80 characters or less.'],
            ]);
        }

        return $tags->all();
    }

    private function storeBase64Photo(User $user, string $photoData, string $name): string
    {
        if (str_contains($photoData, ',')) {
            [, $photoData] = explode(',', $photoData, 2);
        }

        $binary = base64_decode($photoData, true);
        if ($binary === false || strlen($binary) > 4 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'profile_photo_base64' => ['Please choose an image smaller than 4 MB.'],
            ]);
        }
        if (@getimagesizefromstring($binary) === false) {
            throw ValidationException::withMessages([
                'profile_photo_base64' => ['That file is not a photo. Choose a JPG, PNG or WebP image.'],
            ]);
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $extension = 'jpg';
        }

        $path = 'profile-photos/'.$user->id.'-'.now()->format('YmdHis').'-'.Str::random(6).'.'.$extension;
        Storage::disk('public')->put($path, $binary);

        return $path;
    }

    /**
     * The youth profile with the diocese and church names, and the photo the
     * member has now: the user's photo, or one saved by an older app build.
     */
    private function profileJson(User $user, ?YouthProfile $profile): ?array
    {
        if ($profile === null) {
            return null;
        }

        $profile->loadMissing(['diocese:id,name', 'organisationUnit:id,name']);
        $json = $profile->toArray();
        unset($json['diocese'], $json['organisation_unit']);
        $json['profile_photo'] = $user->profile_photo ?: $profile->profile_photo;
        $json['diocese_name'] = $profile->diocese?->name;
        // A listed church, or the name the member typed when theirs was not listed.
        $json['church_name'] = $profile->organisationUnit?->name ?? ($profile->other_church_name ?: null);

        return $json;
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
            'youth_profile' => $this->profileJson($request->user(), $profile),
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

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GuardianConsent;
use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Safeguarding\AgeCategoryService;
use App\Support\ChurchOfUgandaDioceses;
use App\Services\Auth\PhoneNumber;
use App\Services\Auth\RegistrationFollowUp;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class RegistrationController extends Controller
{
    public function __construct(private AgeCategoryService $ages)
    {
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'unique:users,email'],
            // Optional here so older mobile app builds keep working; they verify later via /auth/phone/request.
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'organisation_unit_id' => ['nullable', 'exists:organisation_units,id'],
            // A church that is not in the list, typed by the member.
            'other_church_name' => ['nullable', 'string', 'max:190'],
            // Optional here so older mobile app builds keep working.
            'diocese_id' => ['nullable', 'integer', ChurchOfUgandaDioceses::existsRule()],
            'school_institution' => ['nullable', 'string', 'max:255'],
            'interests' => ['nullable', 'array'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
            'guardian_relationship' => ['nullable', 'string', 'max:100'],
            'guardian_phone' => ['nullable', 'string', 'max:40'],
            'guardian_email' => ['nullable', 'email', 'max:190'],
            'guardian_confirmed' => ['nullable', 'boolean'],
        ]);

        try {
            $category = $this->ages->resolve($data['date_of_birth']);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        if ($this->ages->requiresGuardianConsent($category)) {
            validator($data, [
                'guardian_name' => ['required', 'string', 'max:150'],
                'guardian_relationship' => ['required', 'string', 'max:100'],
                'guardian_phone' => ['required', 'string', 'max:40'],
                'guardian_confirmed' => ['required', 'accepted'],
            ])->validate();
        }

        $phones = app(PhoneNumber::class);
        $phone = filled($data['phone'] ?? null) ? $phones->normalise((string) $data['phone']) : null;
        if ($phone && filled($data['guardian_phone'] ?? null)
            && $phones->normalise((string) $data['guardian_phone'], 'guardian_phone') === $phone) {
            throw ValidationException::withMessages([
                'guardian_phone' => ["Your parent or guardian's number must be different from your own."],
            ]);
        }

        $result = DB::transaction(function () use ($data, $category, $phone): array {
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
                // A typed church name means theirs was not in the list.
                'organisation_unit_id' => filled($data['other_church_name'] ?? null) ? null : ($data['organisation_unit_id'] ?? null),
                'other_church_name' => filled($data['other_church_name'] ?? null) ? trim($data['other_church_name']) : null,
                'diocese_id' => $data['diocese_id'] ?? null,
                'school_institution' => $data['school_institution'] ?? null,
                'interests' => $data['interests'] ?? [],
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

            $token = $user->createToken('mobile')->plainTextToken;

            return compact('user', 'token', 'category');
        });

        $followUp = app(RegistrationFollowUp::class)->run($result['user'], $phone);
        $result['verification'] = [
            'phone_verification_required' => (bool) config('cou_auth.require_phone_verification'),
            'verification_required' => (bool) config('cou_auth.require_phone_verification'),
            'code_channel' => $followUp['code_channel'],
            'phone_code_sent' => $followUp['phone_code_sent'],
            'email_code_sent' => $followUp['email_code_sent'],
            'guardian_sms_sent' => $followUp['guardian_sms_sent'],
        ];

        return response()->json([
            'message' => $category === 'teen'
                ? 'Account created. Guardian consent verification is required before restricted features are enabled.'
                : 'Account created successfully.',
            'data' => $result,
        ], 201);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeviceCredential;
use App\Services\Audit\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Biometric sign-in for the mobile app (concept 8.2).
 *
 * After a normal sign-in, the app creates an EC P-256 key pair in the phone's
 * secure hardware (Android Keystore with setUserAuthenticationRequired and
 * setInvalidatedByBiometricEnrollment; iOS Secure Enclave with
 * .biometryCurrentSet) and registers the public key here. To sign in later,
 * the app asks for a one-time challenge, unlocks the key with BiometricPrompt
 * or Face ID / Touch ID, signs the challenge (SHA256withECDSA) and sends the
 * signature. Fingerprints and face data never leave the phone; the server only
 * holds the public key.
 */
final class BiometricAuthController extends Controller
{
    /** DER prefix that wraps a raw uncompressed P-256 point into SubjectPublicKeyInfo. */
    private const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'devices' => $request->user()->deviceCredentials()->latest()->get()
                ->map(fn (DeviceCredential $device): array => [
                    'id' => $device->uuid,
                    'name' => $device->name,
                    'created_at' => $device->created_at,
                    'last_used_at' => $device->last_used_at,
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:190'],
            'name' => ['required', 'string', 'max:120'],
            'public_key' => ['required', 'string', 'max:2000'],
        ]);
        $user = $request->user();
        $pem = $this->toPem($data['public_key']);

        $existing = $user->deviceCredentials()->where('device_id', $data['device_id'])->first();
        if (! $existing && $user->deviceCredentials()->count() >= (int) config('cou_auth.device_keys.max_per_user', 5)) {
            throw ValidationException::withMessages([
                'device_id' => ['Remove an old phone in Security settings before adding another.'],
            ]);
        }

        // Re-registering the same phone (e.g. after fingerprints changed) replaces its key.
        $credential = $existing ?? new DeviceCredential(['user_id' => $user->id, 'device_id' => $data['device_id']]);
        $credential->fill(['name' => $data['name'], 'public_key' => $pem, 'algorithm' => 'ES256'])->save();

        if ($existing) {
            $user->tokens()->where('name', 'device:'.$credential->uuid)->delete();
        }

        $this->audit->log('device_key.registered', 'identity', $credential, null, ['device' => $credential->name], $user->id);

        return response()->json([
            'message' => 'Fingerprint or face sign-in is on for this phone.',
            'credential_id' => $credential->uuid,
        ], 201);
    }

    public function destroy(Request $request, string $credentialId): JsonResponse
    {
        $credential = $request->user()->deviceCredentials()->where('uuid', $credentialId)->firstOrFail();
        $request->user()->tokens()->where('name', 'device:'.$credential->uuid)->delete();
        $credential->delete();

        $this->audit->log('device_key.removed', 'identity', $credential, null, ['device' => $credential->name], $request->user()->id);

        return response()->json(['message' => 'Biometric sign-in removed from that phone.']);
    }

    public function challenge(Request $request): JsonResponse
    {
        $data = $request->validate(['credential_id' => ['required', 'uuid']]);
        $challenge = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $seconds = (int) config('cou_auth.device_keys.challenge_seconds', 120);

        // Always answer the same way so the endpoint does not reveal which credential ids exist.
        if (DeviceCredential::query()->where('uuid', $data['credential_id'])->exists()) {
            Cache::put($this->cacheKey($data['credential_id']), $challenge, $seconds);
        }

        return response()->json(['challenge' => $challenge, 'expires_in' => $seconds]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'credential_id' => ['required', 'uuid'],
            'signature' => ['required', 'string', 'max:400'],
        ]);

        $challenge = Cache::pull($this->cacheKey($data['credential_id']));
        $credential = DeviceCredential::query()->with('user')->where('uuid', $data['credential_id'])->first();
        $signature = base64_decode(strtr($data['signature'], '-_', '+/'), true);

        $valid = is_string($challenge)
            && $credential !== null
            && $signature !== false
            && openssl_verify($challenge, $signature, $credential->public_key, OPENSSL_ALGO_SHA256) === 1;

        if (! $valid) {
            throw ValidationException::withMessages([
                'signature' => ['Biometric sign-in failed. Sign in with your password instead.'],
            ]);
        }

        $user = $credential->user;
        $credential->forceFill(['last_used_at' => now()])->save();
        $tokenName = 'device:'.$credential->uuid;
        $user->tokens()->where('name', $tokenName)->delete();

        $this->audit->log('device_key.login', 'identity', $credential, null, ['device' => $credential->name], $user->id);

        return response()->json([
            'token' => $user->createToken($tokenName)->plainTextToken,
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
        ]);
    }

    private function cacheKey(string $credentialId): string
    {
        return 'device-key-challenge:'.$credentialId;
    }

    /**
     * Accepts a PEM public key, a base64 DER SubjectPublicKeyInfo (Android
     * getEncoded()) or a base64 raw 65-byte P-256 point (iOS external
     * representation). Only P-256 keys are accepted.
     */
    private function toPem(string $key): string
    {
        $key = trim($key);

        if (! str_starts_with($key, '-----BEGIN')) {
            $der = base64_decode(strtr($key, '-_', '+/'), true);

            if ($der !== false && strlen($der) === 65 && $der[0] === "\x04") {
                $der = hex2bin(self::P256_SPKI_PREFIX).$der;
            }

            $key = $der === false ? '' : "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n").'-----END PUBLIC KEY-----';
        }

        $resource = $key !== '' ? openssl_pkey_get_public($key) : false;
        $details = $resource ? openssl_pkey_get_details($resource) : false;

        if (! $details || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC || ($details['ec']['curve_name'] ?? null) !== 'prime256v1') {
            throw ValidationException::withMessages([
                'public_key' => ['The public key must be an EC P-256 key.'],
            ]);
        }

        return $details['key'];
    }
}

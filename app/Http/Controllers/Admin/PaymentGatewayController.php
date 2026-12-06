<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\PaymentGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PaymentGatewayController extends Controller
{
    public function index(Request $request): View
    {
        $query = PaymentGateway::query();

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('provider', 'like', "%{$search}%")
                    ->orWhere('currency', 'like', "%{$search}%");
            });
        }

        $status = (string) $request->query('status', '');
        if ($status === 'enabled') {
            $query->where('is_enabled', true);
        } elseif ($status === 'disabled') {
            $query->where('is_enabled', false);
        }

        $mode = (string) $request->query('mode', '');
        if ($mode === 'test') {
            $query->where('is_test_mode', true);
        } elseif ($mode === 'live') {
            $query->where('is_test_mode', false);
        }

        return view('admin.payment_gateways.index', [
            'items' => $query
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(12)
                ->withQueryString(),
            'stats' => [
                'total' => PaymentGateway::count(),
                'enabled' => PaymentGateway::where('is_enabled', true)->count(),
                'live' => PaymentGateway::where('is_test_mode', false)->count(),
                'test' => PaymentGateway::where('is_test_mode', true)->count(),
            ],
            'filters' => [
                'q' => $search,
                'status' => $status,
                'mode' => $mode,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normaliseRequestSlug($request);
        $data = $this->validated($request);
        $this->assertSecureProviderUrls($request);
        $modelData = Arr::only($data, ['name', 'slug', 'provider', 'currency', 'sort_order']);

        PaymentGateway::create([
            ...$modelData,
            'currency' => strtoupper($data['currency']),
            'credentials' => $this->credentials($request),
            'settings' => $this->settings($request),
            'is_enabled' => $request->boolean('is_enabled'),
            'is_test_mode' => $request->boolean('is_test_mode') || \App\Services\Payments\PaymentGatewayManager::isTest($data['provider']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return back()->with('success', 'Payment gateway added successfully.');
    }

    public function update(Request $request, PaymentGateway $paymentGateway): RedirectResponse
    {
        $this->normaliseRequestSlug($request);
        $data = $this->validated($request, $paymentGateway);
        $this->assertSecureProviderUrls($request);
        $modelData = Arr::only($data, ['name', 'slug', 'provider', 'currency', 'sort_order']);

        $existingSettings = is_array($paymentGateway->settings) ? $paymentGateway->settings : [];
        $existingCredentials = is_array($paymentGateway->credentials) ? $paymentGateway->credentials : [];

        if (! filled($existingCredentials['webhook_secret'] ?? null)
            && filled($existingSettings['webhook_secret'] ?? null)) {
            $existingCredentials['webhook_secret'] = (string) $existingSettings['webhook_secret'];
        }
        unset($existingSettings['webhook_secret']);

        $paymentGateway->update([
            ...$modelData,
            'currency' => strtoupper($data['currency']),
            'credentials' => $this->credentials($request, $existingCredentials),
            'settings' => $this->settings($request, $existingSettings),
            'is_enabled' => $request->boolean('is_enabled'),
            'is_test_mode' => $request->boolean('is_test_mode') || \App\Services\Payments\PaymentGatewayManager::isTest($data['provider']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return back()->with('success', 'Payment gateway updated successfully.');
    }

    public function destroy(PaymentGateway $paymentGateway): RedirectResponse
    {
        if (Donation::query()->where('payment_gateway_id', $paymentGateway->id)->exists()) {
            return back()->withErrors([
                'gateway' => 'This payment gateway has donation history and cannot be deleted. Disable it instead.',
            ]);
        }

        $paymentGateway->delete();

        return back()->with('success', 'Payment gateway deleted successfully.');
    }

    private function validated(Request $request, ?PaymentGateway $paymentGateway = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required', 'string', 'max:120',
                Rule::unique('payment_gateways', 'slug')->ignore($paymentGateway?->getKey()),
            ],
            'provider' => ['required', 'string', 'max:80'],
            'currency' => ['required', 'string', 'size:3'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'callback_url' => ['nullable', 'url:http,https', 'max:2048'],
            'webhook_url' => ['nullable', 'url:http,https', 'max:2048'],
            'initialize_url' => ['nullable', 'url:http,https', 'max:2048'],
            // May contain {reference}, which the URL rule would reject, so check it with a sample value.
            'status_url' => ['nullable', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail): void {
                $sample = str_replace('{reference}', 'sample-reference', (string) $value);
                if (! filter_var($sample, FILTER_VALIDATE_URL) || ! in_array(strtolower((string) parse_url($sample, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                    $fail('The status URL must be a valid http or https address. Use {reference} where the gift reference goes.');
                }
            }],
            'base_url' => ['nullable', 'url:http,https', 'max:2048'],
            'target_environment' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', 'string', 'size:2'],
            'timeout' => ['nullable', 'integer', 'min:5', 'max:120'],
            'webhook_secret' => ['nullable', 'string', 'max:2000'],
            'api_key' => ['nullable', 'string', 'max:2000'],
            'api_secret' => ['nullable', 'string', 'max:2000'],
            'subscription_key' => ['nullable', 'string', 'max:2000'],
            'api_user' => ['nullable', 'string', 'max:255'],
            'client_id' => ['nullable', 'string', 'max:2000'],
            'client_secret' => ['nullable', 'string', 'max:2000'],
            'wallet_id' => ['nullable', 'string', 'max:255'],
            'charges_category' => ['nullable', Rule::in(['ChargeWallet', 'ChargeCustomer'])],
            'test_outcome' => ['nullable', Rule::in(array_keys(\App\Services\Payments\Drivers\TestGatewayDriver::OUTCOMES))],
            // Merchant code / bank transfer details shown to members.
            'merchant_network' => ['nullable', 'string', 'max:80'],
            'merchant_code' => ['nullable', 'string', 'max:60'],
            'merchant_name' => ['nullable', 'string', 'max:120'],
            'merchant_ussd' => ['nullable', 'string', 'max:60', 'regex:/^[0-9*#+ ]+$/'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_name' => ['nullable', 'string', 'max:160'],
            'bank_account_number' => ['nullable', 'string', 'max:60'],
            'bank_branch' => ['nullable', 'string', 'max:120'],
            'bank_swift' => ['nullable', 'string', 'max:20'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
        ], [
            'merchant_ussd.regex' => 'The USSD code may only contain digits, *, # and +, for example *165*3*123456#.',
        ]);

        // A merchant code / bank transfer method needs something for members to pay to.
        if (\App\Services\Payments\ManualPayments::isManual($request->input('provider'))
            && ! $request->filled('merchant_code') && ! $request->filled('bank_account_number')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'merchant_code' => 'Enter a merchant code, a bank account number, or both, so members know where to pay.',
            ]);
        }

        return $validated;
    }

    private function assertSecureProviderUrls(Request $request): void
    {
        if (! app()->environment('production')) {
            return;
        }

        $errors = [];
        foreach (['callback_url', 'webhook_url', 'initialize_url', 'status_url', 'base_url'] as $field) {
            if (! $request->filled($field)) {
                continue;
            }

            $url = trim((string) $request->input($field));
            if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
                $errors[$field] = 'Production payment URLs must use HTTPS.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function credentials(Request $request, array $existing = []): array
    {
        $fields = [
            'api_key',
            'api_secret',
            'subscription_key',
            'api_user',
            'client_id',
            'client_secret',
            'wallet_id',
            'webhook_secret',
        ];

        $credentials = $existing;

        foreach ($fields as $field) {
            if ($request->filled($field)) {
                $credentials[$field] = trim((string) $request->input($field));
            }
        }

        return array_filter($credentials, static fn ($value): bool => filled($value));
    }

    private function settings(Request $request, array $existing = []): array
    {
        $settings = $existing;
        unset($settings['webhook_secret']);

        foreach (['callback_url', 'webhook_url', 'initialize_url', 'status_url', 'base_url', 'target_environment', 'country', 'charges_category', 'test_outcome', ...\App\Services\Payments\ManualPayments::FIELDS] as $field) {
            if ($request->filled($field)) {
                $value = trim((string) $request->input($field));
                $settings[$field] = $field === 'country' ? strtoupper($value) : $value;
            } elseif ($request->has($field)) {
                unset($settings[$field]);
            }
        }

        if ($request->filled('timeout')) {
            $settings['timeout'] = (int) $request->input('timeout');
        } elseif ($request->has('timeout')) {
            unset($settings['timeout']);
        }

        return array_filter($settings, static fn ($value): bool => filled($value));
    }

    private function normaliseRequestSlug(Request $request): void
    {
        $source = $request->filled('slug')
            ? (string) $request->input('slug')
            : (string) $request->input('name');

        $request->merge([
            'slug' => Str::slug($source),
            'currency' => strtoupper(trim((string) $request->input('currency'))),
            'country' => strtoupper(trim((string) $request->input('country', ''))),
        ]);
    }
}

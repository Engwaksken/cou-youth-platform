<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Payment methods are on by default when added, and the give form starts with one chosen. */
final class PaymentMethodDefaultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_payment_method_form_starts_enabled(): void
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);
        config(['cou_auth.admin_two_factor' => false]);

        $html = $this->actingAs($admin)->get(route('admin.payment-gateways.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input type="checkbox" name="is_enabled" value="1"\s+checked/', $html);
    }

    public function test_give_form_preselects_the_first_payment_method(): void
    {
        foreach (['Airtel Money' => 2, 'ioTec Pay' => 1] as $name => $order) {
            PaymentGateway::create([
                'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'provider' => 'iotec', 'currency' => 'UGX',
                'credentials' => [], 'settings' => ['test_outcome' => 'successful'], 'is_test_mode' => false, 'is_enabled' => true, 'sort_order' => $order,
            ]);
        }
        $member = User::factory()->create();

        $html = $this->actingAs($member)->get(route('youth.donations'))->assertOk()->getContent();

        $first = PaymentGateway::query()->where('name', 'ioTec Pay')->value('id');
        $this->assertMatchesRegularExpression('/<option value="'.$first.'"[^>]*\s+selected/', $html);
    }
}

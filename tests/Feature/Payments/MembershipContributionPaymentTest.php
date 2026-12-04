<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\Donation;
use App\Models\OrganisationUnit;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use App\Services\Payments\DonationStatusUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class MembershipContributionPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_sees_only_fees_for_their_church_and_what_is_left(): void
    {
        $diocese = OrganisationUnit::factory()->create(['type' => 'diocese', 'name' => 'Home Diocese']);
        $parish = OrganisationUnit::factory()->create(['parent_id' => $diocese->id]);
        $other = OrganisationUnit::factory()->create(['type' => 'diocese', 'name' => 'Other Diocese']);
        $youth = $this->youth($parish);

        $everyone = $this->fee('Annual membership', 20000);
        $dioceseFee = $this->fee('Diocese levy', 5000, $diocese->id);
        $this->fee('Elsewhere levy', 7000, $other->id);
        $this->fee('Old fee', 1000, null, false);
        $this->payment($everyone, $youth, 15000);

        Sanctum::actingAs($youth);
        $response = $this->getJson('/api/v1/membership-contributions')->assertOk()->assertJsonCount(2, 'data');
        $rows = collect($response->json('data'))->keyBy('id');
        $this->assertEquals(5000, $rows[$everyone]['remaining']);
        $this->assertEquals(100, $rows[$everyone]['minimum']);
        $this->assertEquals(5000, $rows[$dioceseFee]['remaining']);

        $this->actingAs($youth)->get(route('youth.donations'))->assertOk()
            ->assertSee('Contributions due')->assertSee('Annual membership, ')->assertSee('Diocese levy')->assertDontSee('Elsewhere levy');
    }

    public function test_payment_is_checked_against_the_fee(): void
    {
        $youth = $this->youth();
        $gateway = $this->liveGateway();
        $fee = $this->fee('Annual membership', 20000);
        $foreign = $this->fee('Elsewhere levy', 7000, OrganisationUnit::factory()->create()->id);
        Sanctum::actingAs($youth);

        $this->postJson('/api/v1/donations', ['membership_fee_id' => $fee, 'payment_gateway_id' => $gateway->id, 'amount' => 25000, 'currency' => 'UGX'])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson('/api/v1/donations', ['membership_fee_id' => $foreign, 'payment_gateway_id' => $gateway->id, 'amount' => 7000, 'currency' => 'UGX'])
            ->assertStatus(422)->assertJsonValidationErrors('membership_fee_id');

        $this->payment($fee, $youth, 20000);
        $this->postJson('/api/v1/donations', ['membership_fee_id' => $fee, 'payment_gateway_id' => $gateway->id, 'amount' => 1000, 'currency' => 'UGX'])
            ->assertStatus(422)->assertJsonValidationErrors('membership_fee_id');
        $this->assertSame(0, Donation::query()->count());
    }

    public function test_portal_starts_a_contribution_payment_linked_to_the_fee(): void
    {
        $youth = $this->youth();
        $gateway = $this->liveGateway();
        $fee = $this->fee('Annual membership', 20000);

        // The gateway cannot reach a provider here, so the payment stops at the start.
        $this->actingAs($youth)->post(route('youth.donations.store'), [
            '_form' => 'fee', 'membership_fee_id' => $fee, 'payment_gateway_id' => $gateway->id,
            'amount' => 20000, 'currency' => 'UGX', 'campaign_id' => null, 'is_anonymous' => '1',
        ]);

        $donation = Donation::query()->firstOrFail();
        $this->assertSame($fee, (int) $donation->membership_fee_id);
        $this->assertFalse($donation->is_anonymous);
        $this->assertNull($donation->campaign_id);
    }

    public function test_successful_payment_records_the_contribution_once_and_stays_out_of_donation_totals(): void
    {
        $youth = $this->youth();
        $gateway = $this->liveGateway();
        $fee = $this->fee('Annual membership', 20000);
        $donation = Donation::create([
            'reference' => (string) Str::uuid(), 'membership_fee_id' => $fee, 'user_id' => $youth->id,
            'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX', 'status' => 'pending',
            'donor_name' => $youth->name, 'donor_email' => $youth->email,
        ]);

        $updater = app(DonationStatusUpdater::class);
        $updater->apply($donation, 'SUCCESSFUL', 'TX-1');
        $updater->apply($donation->fresh(), 'SUCCESSFUL', 'TX-1');
        app(\App\Services\Finance\MembershipContributions::class)->recordFromDonation($donation->fresh());

        $payments = DB::table('membership_fee_payments')->get();
        $this->assertCount(1, $payments);
        $this->assertSame($donation->id, (int) $payments[0]->donation_id);
        $this->assertSame('paid', $payments[0]->status);
        $this->assertEquals(20000, (float) $payments[0]->amount);
        $this->assertStringStartsWith('Online: ', $payments[0]->payment_method);
        $this->assertStringStartsWith('COU-RCP-', $payments[0]->reference);

        Sanctum::actingAs($youth);
        $this->getJson('/api/v1/membership-contributions')->assertJsonPath('data.0.is_paid', true);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.donations.index', ['purpose' => 'contributions']))
            ->assertOk()->assertSee('Contribution')->assertSee('Annual membership, '.now()->year);
        $this->assertSame(0, Donation::query()->gifts()->count());
        $this->actingAs($youth)->get(route('youth.donations'))->assertOk()->assertSee('UGX 0');
    }

    public function test_test_payment_never_records_a_contribution(): void
    {
        $admin = $this->admin();
        $fee = $this->fee('Annual membership', 20000);
        $gateway = PaymentGateway::create(['name' => 'Practice', 'slug' => 'practice', 'provider' => 'test', 'currency' => 'UGX', 'is_enabled' => true, 'is_test_mode' => true, 'settings' => ['test_outcome' => 'success']]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/donations', ['membership_fee_id' => $fee, 'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX'])
            ->assertCreated()->assertJsonPath('data.donation.status', 'test_successful');
        $this->assertSame(0, DB::table('membership_fee_payments')->count());
    }

    private function youth(?OrganisationUnit $unit = null): User
    {
        $user = User::factory()->create();
        YouthProfile::query()->create(['user_id' => $user->id, 'date_of_birth' => now()->subYears(20)->toDateString(), 'age_category' => 'young_adult', 'organisation_unit_id' => $unit?->id, 'diocese_id' => $unit?->parent_id]);

        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    private function liveGateway(): PaymentGateway
    {
        return PaymentGateway::create(['name' => 'Card', 'slug' => 'card', 'provider' => 'http', 'currency' => 'UGX', 'is_enabled' => true, 'is_test_mode' => true, 'settings' => []]);
    }

    private function fee(string $name, int $amount, ?int $unitId = null, bool $active = true): int
    {
        return (int) DB::table('membership_fees')->insertGetId([
            'name' => $name, 'year' => now()->year, 'amount' => $amount, 'currency' => 'UGX',
            'organisation_unit_id' => $unitId, 'is_active' => $active, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function payment(int $feeId, User $user, int $amount): void
    {
        DB::table('membership_fee_payments')->insert([
            'membership_fee_id' => $feeId, 'user_id' => $user->id, 'member_name' => $user->name, 'amount' => $amount,
            'currency' => 'UGX', 'paid_at' => now(), 'status' => 'paid', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

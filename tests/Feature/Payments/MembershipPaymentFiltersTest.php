<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\Donation;
use App\Models\OrganisationUnit;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use App\Services\Finance\MembershipContributions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Admins filter membership fee payments by diocese, church and period; totals follow the filters. */
final class MembershipPaymentFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $fee;

    private OrganisationUnit $kampala;

    private OrganisationUnit $mukono;

    private OrganisationUnit $ntinda;

    private OrganisationUnit $kireka;

    private OrganisationUnit $seeta;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 10:00:00');

        $this->admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $this->admin->id, 'role' => 'super_admin', 'is_active' => true]);

        $this->kampala = OrganisationUnit::factory()->create(['type' => 'diocese', 'name' => 'Kampala']);
        $this->mukono = OrganisationUnit::factory()->create(['type' => 'diocese', 'name' => 'Mukono']);
        $parish = OrganisationUnit::factory()->create(['type' => 'parish', 'name' => 'Ntinda Parish', 'parent_id' => $this->kampala->id]);
        $this->ntinda = OrganisationUnit::factory()->create(['type' => 'local_church', 'name' => 'St Luke Ntinda', 'parent_id' => $parish->id]);
        $this->kireka = OrganisationUnit::factory()->create(['type' => 'local_church', 'name' => 'St Paul Kireka', 'parent_id' => $parish->id]);
        $this->seeta = OrganisationUnit::factory()->create(['type' => 'local_church', 'name' => 'St Mark Seeta', 'parent_id' => $this->mukono->id]);

        $this->fee = (int) DB::table('membership_fees')->insertGetId([
            'name' => 'Annual membership', 'year' => 2026, 'amount' => 20000, 'currency' => 'UGX',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->payment('Alice Ntinda', 10000, $this->ntinda, '2026-12-02');
        $this->payment('Brian Kireka', 20000, $this->kireka, '2026-11-15');
        $this->payment('Carol Seeta', 5000, $this->seeta, '2026-12-03');
        $this->payment('Dan Seeta', 7000, $this->seeta, '2025-06-10');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_payments_tab_lists_every_payment_with_its_church(): void
    {
        $this->page()->assertOk()
            ->assertSee('Alice Ntinda')->assertSee('Brian Kireka')->assertSee('Carol Seeta')->assertSee('Dan Seeta')
            ->assertSee('St Luke Ntinda')
            ->assertSee('name="church_id"', false)
            ->assertSee('data-diocese="'.$this->kampala->id.'"', false)
            ->assertSee('4 payments');
    }

    public function test_filter_by_diocese(): void
    {
        $this->page(['diocese_id' => $this->kampala->id])->assertOk()
            ->assertSee('Alice Ntinda')->assertSee('Brian Kireka')
            ->assertDontSee('Carol Seeta')->assertDontSee('Dan Seeta')
            ->assertSee('2 payments')->assertSee('30,000 collected');
    }

    public function test_filter_by_church(): void
    {
        $this->page(['church_id' => $this->seeta->id])->assertOk()
            ->assertSee('Carol Seeta')->assertSee('Dan Seeta')
            ->assertDontSee('Alice Ntinda')->assertDontSee('Brian Kireka')
            ->assertSee('12,000 collected');
    }

    public function test_filter_by_period(): void
    {
        $this->page(['period' => 'this_month'])->assertOk()
            ->assertSee('Alice Ntinda')->assertSee('Carol Seeta')
            ->assertDontSee('Brian Kireka')->assertDontSee('Dan Seeta')
            ->assertSee('1 Dec 2026 – 31 Dec 2026');

        $this->page(['period' => 'last_year'])->assertSee('Dan Seeta')->assertDontSee('Alice Ntinda');

        $this->page(['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30'])
            ->assertSee('Brian Kireka')->assertDontSee('Alice Ntinda')->assertDontSee('Carol Seeta')
            ->assertSee('name="from"', false);
    }

    public function test_filters_combine(): void
    {
        $this->page(['diocese_id' => $this->mukono->id, 'church_id' => $this->seeta->id, 'period' => 'this_year'])
            ->assertSee('Carol Seeta')->assertDontSee('Dan Seeta')->assertDontSee('Alice Ntinda')
            ->assertSee('1 payment ');

        $this->page(['diocese_id' => $this->kampala->id, 'period' => 'last_year'])
            ->assertSee('No membership payments match these filters.');
    }

    public function test_bad_dates_are_ignored(): void
    {
        $this->page(['period' => 'custom', 'from' => 'not-a-date'])->assertOk()->assertSee('4 payments');
    }

    public function test_recording_a_payment_with_a_church_files_it_under_the_churchs_diocese(): void
    {
        $this->actingAs($this->admin)->post(route('admin.membership-fees.payments.store'), [
            'membership_fee_id' => $this->fee, 'member_name' => 'Eve Kireka', 'amount' => 3000, 'currency' => 'UGX',
            'paid_at' => '2026-12-05 09:00', 'organisation_unit_id' => $this->kireka->id,
        ])->assertSessionHasNoErrors();

        $row = DB::table('membership_fee_payments')->where('member_name', 'Eve Kireka')->first();
        $this->assertSame($this->kireka->id, (int) $row->organisation_unit_id);
        $this->assertSame($this->kampala->id, (int) $row->diocese_id);

        $this->actingAs($this->admin)->post(route('admin.membership-fees.payments.store'), [
            'membership_fee_id' => $this->fee, 'member_name' => 'Wrong Diocese', 'amount' => 3000, 'currency' => 'UGX',
            'paid_at' => '2026-12-05 09:00', 'organisation_unit_id' => $this->kireka->id, 'diocese_id' => $this->mukono->id,
        ])->assertSessionHasErrors('organisation_unit_id');
    }

    public function test_online_contribution_records_the_members_church(): void
    {
        $member = User::factory()->create();
        YouthProfile::query()->create([
            'user_id' => $member->id, 'date_of_birth' => '2005-01-01', 'age_category' => 'young_adult',
            'organisation_unit_id' => $this->ntinda->id, 'diocese_id' => $this->kampala->id,
        ]);
        $gateway = PaymentGateway::create(['name' => 'Card', 'slug' => 'card', 'provider' => 'http', 'currency' => 'UGX', 'is_enabled' => true, 'is_test_mode' => true, 'settings' => []]);
        $donation = Donation::create([
            'reference' => (string) Str::uuid(), 'membership_fee_id' => $this->fee, 'user_id' => $member->id,
            'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX', 'status' => 'successful', 'paid_at' => now(),
        ]);

        app(MembershipContributions::class)->recordFromDonation($donation);

        $row = DB::table('membership_fee_payments')->where('donation_id', $donation->id)->first();
        $this->assertSame($this->ntinda->id, (int) $row->organisation_unit_id);
        $this->assertSame($this->kampala->id, (int) $row->diocese_id);
    }

    private function page(array $query = [])
    {
        return $this->actingAs($this->admin)->get(route('admin.membership-fees.index', $query));
    }

    private function payment(string $name, int $amount, OrganisationUnit $church, string $date): void
    {
        $diocese = $church->parent_id === $this->mukono->id ? $this->mukono : $this->kampala;
        DB::table('membership_fee_payments')->insert([
            'membership_fee_id' => $this->fee, 'member_name' => $name, 'amount' => $amount, 'currency' => 'UGX',
            'paid_at' => $date.' 12:00:00', 'status' => 'paid', 'diocese_id' => $diocese->id, 'organisation_unit_id' => $church->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

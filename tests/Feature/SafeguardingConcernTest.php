<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\OrganisationUnit;
use App\Models\SafeguardingConcern;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Concept section 11: a private "Report a concern" channel to safeguarding officers. */
class SafeguardingConcernTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{to: string, message: string}> */
    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();

        $outbox = &$this->sms;
        $this->app->instance(SmsSender::class, new class($outbox) extends SmsSender
        {
            public function __construct(private array &$outbox) {}

            public function send(string $phone, string $message): bool
            {
                $this->outbox[] = ['to' => $phone, 'message' => $message];

                return true;
            }
        });
    }

    private function officer(?int $unitId, string $phone): User
    {
        $user = User::factory()->create(['phone' => $phone, 'phone_verified_at' => now()]);
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'safeguarding_officer', 'organisation_unit_id' => $unitId, 'is_active' => true]);

        return $user;
    }

    private function member(int $unitId): User
    {
        $user = User::factory()->create();
        YouthProfile::create(['user_id' => $user->id, 'date_of_birth' => now()->subYears(16), 'age_category' => 'teen', 'organisation_unit_id' => $unitId, 'interests' => []]);

        return $user;
    }

    public function test_member_reports_a_concern_that_is_encrypted_and_urgent_ones_text_the_right_officers(): void
    {
        $kigezi = OrganisationUnit::query()->where('name', 'Kigezi Diocese')->firstOrFail()->id;
        $other = OrganisationUnit::query()->where('type', 'diocese')->whereKeyNot($kigezi)->firstOrFail()->id;
        $this->officer(null, '256772000001');      // provincial
        $this->officer($kigezi, '256772000002');   // same diocese
        $this->officer($other, '256772000003');    // another diocese

        $member = $this->member($kigezi);
        $this->actingAs($member)->get(route('safeguarding.concerns.create'))->assertOk()->assertSee('Uganda Child Helpline');

        $this->post(route('safeguarding.concerns.store'), [
            'category' => 'inappropriate_contact',
            'about' => 'A leader at my fellowship',
            'description' => 'He keeps sending me private messages late at night.',
            'urgent' => 1,
            'contact_ok' => 1,
        ])->assertRedirect(route('safeguarding.concerns.create'))->assertSessionHas('concern_reference');

        $concern = SafeguardingConcern::query()->firstOrFail();
        $this->assertSame('He keeps sending me private messages late at night.', $concern->description);
        $this->assertStringNotContainsString('private messages', (string) DB::table('safeguarding_concerns')->value('description'));

        $this->assertEqualsCanonicalizing(['256772000001', '256772000002'], array_column($this->sms, 'to'));
        $this->assertStringNotContainsString('private messages', $this->sms[0]['message']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'safeguarding_concern.reported']);
    }

    public function test_only_safeguarding_officers_covering_the_unit_can_open_a_case(): void
    {
        config(['cou_auth.step_up.enabled' => true]);
        $kigezi = OrganisationUnit::query()->where('name', 'Kigezi Diocese')->firstOrFail()->id;
        $other = OrganisationUnit::query()->where('type', 'diocese')->whereKeyNot($kigezi)->firstOrFail()->id;
        $concern = SafeguardingConcern::create([
            'reporter_user_id' => $this->member($kigezi)->id, 'organisation_unit_id' => $kigezi,
            'category' => 'bullying', 'about' => 'Classmate', 'description' => 'Bullying at camp.', 'status' => 'new',
        ]);

        $contentManager = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $contentManager->id, 'role' => 'provincial_admin', 'is_active' => true]);
        $this->actingAs($contentManager)->get(route('admin.safeguarding-concerns.index'))->assertForbidden();

        $elsewhere = $this->officer($other, '256772000003');
        $this->actingAs($elsewhere)->get(route('admin.safeguarding-concerns.index'))->assertOk()->assertDontSee($concern->reference);

        $local = $this->officer($kigezi, '256772000002');
        $this->actingAs($local)->get(route('admin.safeguarding-concerns.index'))->assertOk()->assertSee($concern->reference)->assertDontSee('Bullying at camp.');

        // Opening the details needs a fresh step-up check.
        $this->get(route('admin.safeguarding-concerns.show', $concern))->assertRedirect(route('two-factor.challenge', ['confirm' => 1]));
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
            ->get(route('admin.safeguarding-concerns.show', $concern))->assertOk()->assertSee('Bullying at camp.');

        $this->assertSame('in_review', $concern->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'safeguarding_concern.opened', 'user_id' => $local->id]);

        $this->put(route('admin.safeguarding-concerns.update', $concern), ['status' => 'closed', 'officer_notes' => 'Spoke to camp director.'])->assertSessionHasNoErrors();
        $this->assertNotNull($concern->fresh()->closed_at);
        $this->assertSame('Spoke to camp director.', $concern->fresh()->officer_notes);

        $this->actingAs($elsewhere)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
            ->get(route('admin.safeguarding-concerns.show', $concern))->assertForbidden();
    }

    public function test_members_track_their_own_reports_without_the_details_being_shown(): void
    {
        $unit = OrganisationUnit::query()->where('type', 'diocese')->firstOrFail()->id;
        $member = $this->member($unit);
        $someoneElse = $this->member($unit);

        $this->actingAs($member)->get(route('safeguarding.concerns.create'))->assertOk()
            ->assertSee('<dialog id="concernDialog" class="y-dialog large"', false)
            ->assertSee('data-dialog-open="concernDialog"', false)
            ->assertSee("You haven't reported anything", false)
            ->assertDontSee('<dialog id="concernDialog" class="y-dialog large" aria-labelledby="concern-form-title"  data-open-on-load', false);

        $this->post(route('safeguarding.concerns.store'), [
            'category' => 'bullying', 'about' => 'Someone at school', 'description' => 'They push me around every break time.',
        ])->assertRedirect(route('safeguarding.concerns.create'));
        $mine = SafeguardingConcern::query()->firstOrFail();

        $this->actingAs($someoneElse)->post(route('safeguarding.concerns.store'), [
            'category' => 'other', 'about' => 'Other person', 'description' => 'A different report entirely.',
        ]);
        $theirs = SafeguardingConcern::query()->whereKeyNot($mine->id)->firstOrFail();
        $this->flushSession(); // drop the other member's "thank you" flash, which shows their reference

        $page = $this->actingAs($member)->get(route('safeguarding.concerns.create'))->assertOk();
        $page->assertSee($mine->reference)->assertSee('Bullying or harassment')->assertSee('Received')
            ->assertDontSee($theirs->reference)
            ->assertDontSee('They push me around')->assertDontSee('Someone at school');

        $mine->update(['status' => 'in_review', 'officer_notes' => 'Spoke to the head teacher']);
        $this->get(route('safeguarding.concerns.create'))->assertSee('Being looked into')->assertSee('aria-current="step"', false)->assertDontSee('Spoke to the head teacher');
    }

    public function test_a_failed_report_reopens_the_modal_with_the_errors(): void
    {
        $member = $this->member(OrganisationUnit::query()->where('type', 'diocese')->firstOrFail()->id);

        $this->actingAs($member)->from(route('safeguarding.concerns.create'))
            ->post(route('safeguarding.concerns.store'), ['category' => 'bullying', 'about' => 'Me', 'description' => 'short'])
            ->assertSessionHasErrors('description');

        $this->get(route('safeguarding.concerns.create'))->assertOk()
            ->assertSee('aria-labelledby="concern-form-title"  data-open-on-load', false)
            ->assertSee('value="Me"', false)
            ->assertSee('The description field must be at least 10 characters.');
        $this->assertDatabaseCount('safeguarding_concerns', 0);
    }
}

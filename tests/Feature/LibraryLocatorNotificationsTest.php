<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AcademyCertification;
use App\Models\AcademyTrack;
use App\Models\ChurchLocation;
use App\Models\MediaAsset;
use App\Models\MissionTeam;
use App\Models\MissionUpdate;
use App\Models\NotificationPreference;
use App\Models\OrganisationUnit;
use App\Models\PlatformNotification;
use App\Models\PlatformNotificationReceipt;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use App\Services\Notifications\PlatformUpdateNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LibraryLocatorNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    private function youth(): User
    {
        $user = User::factory()->create();
        YouthProfile::create(['user_id' => $user->id, 'date_of_birth' => now()->subYears(20), 'age_category' => 'youth', 'interests' => []]);

        return $user;
    }

    private function media(array $overrides = []): MediaAsset
    {
        return MediaAsset::query()->create(array_merge([
            'uploaded_by' => User::factory()->create()->id, 'title' => 'Item', 'type' => 'audio', 'path' => 'media/x.mp3',
            'mime_type' => 'audio/mpeg', 'size_bytes' => 10, 'is_published' => true,
        ], $overrides));
    }

    // Admin login wording

    public function test_admin_login_no_longer_shows_the_authorised_administrators_line(): void
    {
        $this->get(route('admin.login'))->assertOk()->assertDontSee('For authorised Church of Uganda Youth Platform administrators.');
    }

    // Media library

    public function test_admin_can_upload_media_with_a_category(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.media.store'), [
            'title' => 'Sunday Sermon', 'type' => 'audio', 'category' => 'sermons', 'description' => 'On servant leadership',
            'file' => UploadedFile::fake()->create('sermon.mp3', 200, 'audio/mpeg'), 'is_published' => '1',
        ])->assertSessionHasNoErrors();

        $media = MediaAsset::query()->firstOrFail();
        $this->assertSame('sermons', $media->category);
        $this->assertSame($admin->id, (int) $media->uploaded_by);
        Storage::disk('public')->assertExists($media->path);
        $this->actingAs($admin)->get(route('admin.media.index'))->assertOk()->assertSee('Sunday Sermon');
    }

    public function test_youth_library_filters_by_search_type_and_topic(): void
    {
        $this->media(['title' => 'Worship Night Live', 'category' => 'worship']);
        $this->media(['title' => 'Leadership Notes', 'type' => 'document', 'path' => 'media/n.pdf', 'category' => 'leadership', 'description' => 'Servant leadership study']);
        $this->media(['title' => 'Hidden Draft', 'is_published' => false]);
        $user = $this->youth();

        $this->actingAs($user)->get(route('youth.media'))->assertOk()->assertSee('Worship Night Live')->assertSee('Leadership Notes')->assertDontSee('Hidden Draft');
        $this->actingAs($user)->get(route('youth.media', ['q' => 'servant']))->assertSee('Leadership Notes')->assertDontSee('Worship Night Live');
        $this->actingAs($user)->get(route('youth.media', ['category' => 'worship']))->assertSee('Worship Night Live')->assertDontSee('Leadership Notes');
        $this->actingAs($user)->get(route('youth.media', ['type' => 'document']))->assertSee('Leadership Notes')->assertDontSee('Worship Night Live');
    }

    // Church locator

    public function test_churches_near_me_lists_only_churches_within_the_chosen_distance(): void
    {
        $kampala = OrganisationUnit::query()->create(['name' => 'Kampala Cathedral', 'type' => 'parish']);
        $entebbe = OrganisationUnit::query()->create(['name' => 'Entebbe Parish', 'type' => 'parish']);
        $gulu = OrganisationUnit::query()->create(['name' => 'Gulu Parish', 'type' => 'parish']);
        $unmapped = OrganisationUnit::query()->create(['name' => 'Unmapped Parish', 'type' => 'parish']);
        ChurchLocation::query()->create(['organisation_unit_id' => $gulu->id, 'latitude' => 2.78, 'longitude' => 32.30]);
        ChurchLocation::query()->create(['organisation_unit_id' => $entebbe->id, 'latitude' => 0.06, 'longitude' => 32.46]);
        ChurchLocation::query()->create(['organisation_unit_id' => $kampala->id, 'latitude' => 0.31, 'longitude' => 32.58]);
        ChurchLocation::query()->create(['organisation_unit_id' => $unmapped->id]);

        // Default 25 km from central Kampala: Kampala only (Entebbe ~32 km, Gulu ~270 km).
        $this->get(route('public.churches', ['lat' => '0.32', 'lng' => '32.58']))
            ->assertOk()
            ->assertSee('1 church within 25 km of you')
            ->assertSee('Kampala Cathedral')
            ->assertDontSee('Entebbe Parish')
            ->assertDontSee('Gulu Parish')
            ->assertSee('1 church without a map location is not included')
            ->assertSee('km away');

        // Widening to 50 km brings in Entebbe, nearest first.
        $this->get(route('public.churches', ['lat' => '0.32', 'lng' => '32.58', 'within' => 50]))
            ->assertSee('2 churches within 50 km')
            ->assertSeeInOrder(['Kampala Cathedral', 'Entebbe Parish'])
            ->assertDontSee('Gulu Parish');

        // Nothing close (far north-east): show the nearest ones and say so.
        $this->get(route('public.churches', ['lat' => '3.50', 'lng' => '34.00']))
            ->assertSee('No churches within 25 km of you')
            ->assertSeeInOrder(['Gulu Parish', 'Kampala Cathedral']);

        $this->get(route('public.churches', ['lat' => '999', 'lng' => 'abc']))->assertOk()->assertSee('Churches near me');
    }

    public function test_admin_church_location_rejects_swapped_or_out_of_uganda_coordinates(): void
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);
        config(['cou_auth.admin_two_factor' => false]);
        $unit = OrganisationUnit::query()->create(['name' => 'Mbarara Parish', 'type' => 'parish']);

        $this->actingAs($admin)->post(route('admin.church-locations.store'), ['organisation_unit_id' => $unit->id, 'latitude' => 30.65, 'longitude' => -0.61])
            ->assertSessionHasErrors(['latitude' => 'The latitude and longitude look swapped. In Uganda the latitude is small (about -1.5 to 4.2) and the longitude about 29.5 to 35.']);
        $this->post(route('admin.church-locations.store'), ['organisation_unit_id' => $unit->id, 'latitude' => 51.5, 'longitude' => -0.12])
            ->assertSessionHasErrors('latitude');
        $this->post(route('admin.church-locations.store'), ['organisation_unit_id' => $unit->id, 'latitude' => -0.61, 'longitude' => 30.65])
            ->assertSessionHasNoErrors();
    }

    // Notification topics

    public function test_members_who_switch_a_topic_off_do_not_receive_it(): void
    {
        $keen = $this->youth();
        $optedOut = $this->youth();
        NotificationPreference::query()->create(['user_id' => $optedOut->id, 'events' => false]);

        app(PlatformUpdateNotificationService::class)->notifyYouth('New event', 'Body', null, null, 'all', null, 'events');

        $notification = PlatformNotification::query()->firstOrFail();
        $this->assertSame('events', $notification->topic);
        $this->assertDatabaseHas('platform_notification_receipts', ['platform_notification_id' => $notification->id, 'user_id' => $keen->id]);
        $this->assertDatabaseMissing('platform_notification_receipts', ['platform_notification_id' => $notification->id, 'user_id' => $optedOut->id]);

        app(PlatformUpdateNotificationService::class)->notifyYouth('General news', 'Body');
        $this->assertSame(2, PlatformNotificationReceipt::query()->where('platform_notification_id', PlatformNotification::query()->latest('id')->value('id'))->count());
    }

    public function test_youth_can_switch_off_mission_notifications(): void
    {
        $user = $this->youth();

        $this->actingAs($user)->get(route('youth.notification-preferences'))->assertOk()->assertSee('Missions');
        $this->actingAs($user)->put(route('youth.notification-preferences.update'), ['in_app' => '1', 'events' => '1'])->assertSessionHasNoErrors();

        $this->assertFalse(NotificationPreference::query()->where('user_id', $user->id)->firstOrFail()->missions);
    }

    public function test_direct_notifications_reach_only_named_members_and_stay_out_of_the_broadcast_list(): void
    {
        $target = $this->youth();
        $bystander = $this->youth();

        app(PlatformUpdateNotificationService::class)->notifyUsers([$target->id], 'Personal Mission News', 'Body', null, 'missions');

        $notification = PlatformNotification::query()->firstOrFail();
        $this->assertSame('direct', $notification->audience);
        $this->assertNotNull($notification->sent_at, 'Marked sent so the scheduler never broadcasts it.');
        $this->assertDatabaseHas('platform_notification_receipts', ['user_id' => $target->id]);
        $this->assertDatabaseMissing('platform_notification_receipts', ['user_id' => $bystander->id]);

        $this->artisan('cou:send-notifications')->assertSuccessful();
        $this->assertSame(1, PlatformNotificationReceipt::query()->count());

        $this->actingAs($this->admin())->get(route('admin.notifications.index'))->assertOk()->assertDontSee('Personal Mission News');
    }

    public function test_mission_and_academy_actions_notify_the_member(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create(['email' => 'member@example.org']);
        $team = MissionTeam::query()->create(['name' => 'Arua Outreach', 'status' => 'active']);

        $this->actingAs($admin)->post(route('admin.missions.members.store', $team), ['member' => 'member@example.org', 'role' => 'member']);
        $story = MissionUpdate::query()->create(['mission_team_id' => $team->id, 'user_id' => $member->id, 'kind' => 'story', 'title' => 'Day One', 'body' => 'Text', 'status' => 'pending']);
        $this->actingAs($admin)->put(route('admin.missions.updates.review', $story), ['status' => 'approved']);

        $titles = PlatformNotification::query()->whereHas('receipts', fn ($q) => $q->where('user_id', $member->id))->pluck('title');
        $this->assertContains('You have joined Arua Outreach', $titles);
        $this->assertContains('Story approved: Day One', $titles);

        $this->actingAs($member)->get(route('youth.notifications'))->assertOk()->assertSee('Story approved: Day One');
    }

    // Certificates

    public function test_certified_member_can_view_their_certificate_and_others_cannot(): void
    {
        $owner = User::factory()->create(['name' => 'Ruth Akello']);
        $track = AcademyTrack::query()->create(['title' => 'Foundations of Leadership', 'level' => 'foundation', 'is_published' => true]);
        $cert = AcademyCertification::query()->create(['academy_track_id' => $track->id, 'user_id' => $owner->id, 'status' => 'certified', 'signed_off_at' => now(), 'certificate_number' => 'COU-LA-2026-0001-000001']);

        $this->actingAs($owner)->get(route('youth.academy'))->assertSee('View &amp; print certificate', false);
        $this->actingAs($owner)->get(route('youth.academy.certificate', $cert))
            ->assertOk()
            ->assertSee('Certificate of Leadership')
            ->assertSee('Ruth Akello')
            ->assertSee('COU-LA-2026-0001-000001');

        $pdf = $this->actingAs($owner)->get(route('youth.academy.certificate', [$cert, 'download' => 1]));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $this->actingAs(User::factory()->create())->get(route('youth.academy.certificate', $cert))->assertNotFound();

        $cert->update(['status' => 'awaiting_signoff']);
        $this->actingAs($owner)->get(route('youth.academy.certificate', $cert))->assertNotFound();
    }
}

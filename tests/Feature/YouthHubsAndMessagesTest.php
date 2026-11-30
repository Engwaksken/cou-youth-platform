<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ChurchLocation;
use App\Models\Content;
use App\Models\MediaAsset;
use App\Models\MemberMessage;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\YouthProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Volunteering, Community Transformation, Advocacy, Pastoral Messages, Podcasts, the Youth Directory, giving and Messages. */
class YouthHubsAndMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['branding.support_email' => 'youth@example.org']);
    }

    private function member(string $name, string $category = 'youth', bool $listed = false): User
    {
        $user = User::factory()->create(['name' => $name]);
        YouthProfile::create([
            'user_id' => $user->id,
            'date_of_birth' => now()->subYears($category === 'teen' ? 15 : 22),
            'age_category' => $category,
            'interests' => ['Football', 'Worship'],
            'profile_public' => $listed,
        ]);

        return $user->fresh();
    }

    private function content(string $type, string $title): Content
    {
        return Content::create([
            'type' => $type, 'title' => $title, 'slug' => \Illuminate\Support\Str::slug($title),
            'summary' => $title.' summary', 'body' => 'Body', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    /** Emails the array mailer captured during the test. */
    private function sentEmails(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->all();
    }

    public function test_content_hubs_list_only_their_own_published_type(): void
    {
        $this->content('volunteering', 'Camp helpers needed');
        $this->content('community_transformation', 'Clean water project');
        $this->content('advocacy', 'Speak up on youth jobs');
        $this->content('pastoral_message', 'Advent letter from the Bishop');
        $this->content('news', 'Ordinary news item');

        $this->actingAs($this->member('Ann'));

        $this->get(route('youth.volunteering'))->assertOk()->assertSee('Camp helpers needed')->assertDontSee('Clean water project')->assertSee('Offer to volunteer');
        $this->get(route('youth.community'))->assertOk()->assertSee('Clean water project')->assertDontSee('Camp helpers needed');
        $this->get(route('youth.advocacy'))->assertOk()->assertSee('Speak up on youth jobs');
        $this->get(route('youth.pastoral-messages'))->assertOk()->assertSee('Advent letter from the Bishop')->assertDontSee('Ordinary news item');
        $this->get(route('public.news', ['type' => 'pastoral_message']))->assertOk()->assertSee('Advent letter from the Bishop');
    }

    public function test_grow_hubs_are_live_and_list_their_own_type(): void
    {
        $this->content('skills', 'Tailoring course');
        $this->content('entrepreneurship', 'Business bootcamp');
        $this->content('career', 'Bank internship');
        $this->content('scholarship', 'University bursary');

        $this->actingAs($this->member('Ann'));

        $this->get(route('youth.skills'))->assertOk()->assertSee('Tailoring course')->assertDontSee('Business bootcamp')->assertDontSee('is coming soon');
        $this->get(route('youth.entrepreneurship'))->assertOk()->assertSee('Business bootcamp');
        $this->get(route('youth.careers'))->assertOk()->assertSee('Bank internship')->assertDontSee('University bursary');
        $this->get(route('youth.scholarships'))->assertOk()->assertSee('University bursary');
    }

    public function test_admins_can_publish_the_new_content_types(): void
    {
        $this->assertContains('pastoral_message', array_keys(\App\Http\Controllers\PublicSiteController::PUBLIC_CONTENT_TYPES));
        $this->assertStringContainsString("'advocacy'=>'Advocacy'", file_get_contents(resource_path('views/admin/content/index.blade.php')));
    }

    public function test_podcasts_page_plays_podcast_episodes_only(): void
    {
        $uploader = User::factory()->create();
        $base = ['uploaded_by' => $uploader->id, 'mime_type' => 'audio/mpeg', 'size_bytes' => 100, 'is_published' => true];
        MediaAsset::create($base + ['title' => 'Episode one: Purpose', 'type' => 'audio', 'path' => 'media/ep1.mp3', 'category' => 'podcasts']);
        MediaAsset::create($base + ['title' => 'Sunday sermon', 'type' => 'audio', 'path' => 'media/sermon.mp3', 'category' => 'sermons']);

        $this->actingAs($this->member('Ben'))
            ->get(route('youth.podcasts'))
            ->assertOk()
            ->assertSee('Episode one: Purpose')
            ->assertSee('<audio controls', false)
            ->assertDontSee('Sunday sermon');
    }

    public function test_directory_lists_only_adults_who_chose_to_be_listed(): void
    {
        $viewer = $this->member('Viewer Person', 'youth', true);
        $this->member('Listed Adult', 'young_adult', true);
        $this->member('Private Adult', 'youth', false);
        $this->member('Listed Teen', 'teen', true);
        $blocked = $this->member('Blocked Adult', 'youth', true);
        UserBlock::create(['blocker_id' => $viewer->id, 'blocked_id' => $blocked->id]);

        $this->actingAs($viewer)->get(route('youth.directory'))
            ->assertOk()
            ->assertSee('Listed Adult')
            ->assertSee('Football')
            ->assertSee('/messages/compose?to=member', false)
            ->assertDontSee('Private Adult')
            ->assertDontSee('Listed Teen')
            ->assertDontSee('Blocked Adult')
            ->assertDontSee('COMING SOON');
    }

    public function test_teens_cannot_browse_the_directory(): void
    {
        $this->member('Listed Adult', 'youth', true);

        $this->actingAs($this->member('Teen', 'teen'))->get(route('youth.directory'))
            ->assertOk()
            ->assertSee('aged 18 and over')
            ->assertDontSee('Listed Adult');
    }

    public function test_give_form_opens_in_a_modal(): void
    {
        $this->actingAs($this->member('Giver'))->get(route('youth.donations'))
            ->assertOk()
            ->assertSee('data-dialog-open="giveDialog"', false)
            ->assertSee('<dialog id="giveDialog" class="y-dialog large"', false)
            ->assertDontSee('<dialog id="giveDialog" class="y-dialog large" aria-labelledby="give-title"  data-open-on-load', false);

        // After a failed submit the modal reopens with the errors.
        $this->from(route('youth.donations'))->post(route('youth.donations.store'), [])->assertRedirect(route('youth.donations'));
        $this->get(route('youth.donations'))->assertSee('data-open-on-load', false);
    }

    public function test_message_the_team_links_to_the_compose_page_instead_of_mailto(): void
    {
        $this->actingAs($this->member('Ann'))->get(route('youth.dashboard'))
            ->assertOk()
            ->assertDontSee('id="composeWindow"', false)
            ->assertSee('href="'.e(route('youth.messages.compose', ['to' => 'team'])).'"', false)
            ->assertDontSee('mailto:youth@example.org', false);
    }

    public function test_message_to_the_team_is_emailed_and_kept_in_sent(): void
    {
        $sender = $this->member('Ann Sender');

        $this->actingAs($sender)
            ->post(route('youth.messages.store'), ['to' => 'team', 'subject' => 'I would like to volunteer', 'body' => 'I can help at camp.'])
            ->assertRedirect(route('youth.messages', ['folder' => 'sent']))
            ->assertSessionHas('success');

        $message = MemberMessage::sole();
        $this->assertSame('team', $message->recipient_type);
        $this->assertNotNull($message->emailed_at);

        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);
        $email = $emails[0]->getOriginalMessage();
        $this->assertSame('youth@example.org', $email->getTo()[0]->getAddress());
        $this->assertSame($sender->email, $email->getReplyTo()[0]->getAddress());

        $this->get(route('youth.messages', ['folder' => 'sent']))->assertOk()->assertSee('I would like to volunteer')->assertSee('Youth ministry team');
    }

    public function test_church_and_event_links_open_compose_for_members(): void
    {
        $unit = \App\Models\OrganisationUnit::create(['type' => 'local_church', 'name' => 'St Paul Kampala', 'is_active' => true]);
        $church = ChurchLocation::create(['organisation_unit_id' => $unit->id, 'contact_email' => 'stpaul@example.org', 'latitude' => 0.3, 'longitude' => 32.5]);
        $member = $this->member('Ann');

        $this->actingAs($member)->get(route('public.churches'))->assertOk()
            ->assertSee(route('youth.messages.compose', ['to' => 'church:'.$church->id]), false)
            ->assertDontSee('mailto:stpaul@example.org', false);

        $this->get(route('youth.messages.compose', ['to' => 'church:'.$church->id]))->assertOk()
            ->assertSee('name="to" value="church:'.$church->id.'"', false)
            ->assertSee('St Paul Kampala');

        // Older ?compose= links still work: they open the compose page.
        $this->get(route('youth.messages', ['compose' => 'church:'.$church->id, 'subject' => 'Visiting']))
            ->assertRedirect(route('youth.messages.compose', ['to' => 'church:'.$church->id, 'subject' => 'Visiting']));

        $this->post(route('youth.messages.store'), ['to' => 'church:'.$church->id, 'subject' => 'Visiting', 'body' => 'What time is the youth service?'])->assertSessionHas('success');
        $this->assertSame('stpaul@example.org', $this->sentEmails()[0]->getOriginalMessage()->getTo()[0]->getAddress());
    }

    public function test_members_can_message_listed_adults_and_reply(): void
    {
        $ann = $this->member('Ann', 'youth');
        $ben = $this->member('Ben Listed', 'young_adult', true);

        $this->actingAs($ann)->post(route('youth.messages.store'), ['to' => 'member:'.$ben->id, 'subject' => 'Hello', 'body' => 'Join our worship team?'])->assertSessionHas('success');
        $message = MemberMessage::sole();
        $this->assertNull($message->recipient_email, 'Member messages stay in the portal.');
        $this->assertCount(0, $this->sentEmails());

        // Ben sees it unread in his inbox, opens it and can reply although Ann is not listed.
        $this->actingAs($ben)->get(route('youth.dashboard'))->assertSee('Messages, 1 unread');
        $this->get(route('youth.messages'))->assertOk()->assertSee('Hello')->assertSee('mail-row unread', false);
        $this->get(route('youth.messages.show', $message))->assertOk()->assertSee('Join our worship team?')->assertSee('data-reply-to="'.$message->id.'"', false);
        $this->assertNotNull($message->fresh()->read_at);
        $this->post(route('youth.messages.store'), ['to' => 'member:'.$ann->id, 'subject' => 'Re: Hello', 'body' => 'Yes!', 'reply_to_id' => $message->id])->assertSessionHas('success');
        $this->assertSame($message->id, MemberMessage::latest('id')->first()->reply_to_id);
    }

    public function test_member_messages_respect_privacy_and_safeguarding(): void
    {
        $ann = $this->member('Ann', 'youth');
        $private = $this->member('Private', 'youth', false);
        $teen = $this->member('Teen', 'teen', true);
        $listed = $this->member('Listed', 'youth', true);

        $this->actingAs($ann);
        foreach (['member:'.$private->id, 'member:'.$teen->id, 'member:'.$ann->id, 'someone@example.com', 'church:999'] as $to) {
            $this->post(route('youth.messages.store'), ['to' => $to, 'subject' => 'Hi', 'body' => 'Hi', '_form' => 'compose'])->assertSessionHasErrors('to');
        }

        // Teens can write to the team but not to other members.
        $this->actingAs($teen)->post(route('youth.messages.store'), ['to' => 'member:'.$listed->id, 'subject' => 'Hi', 'body' => 'Hi'])->assertSessionHasErrors('to');
        $this->post(route('youth.messages.store'), ['to' => 'team', 'subject' => 'Help', 'body' => 'Question'])->assertSessionHas('success');

        $this->assertSame(1, MemberMessage::count());
    }

    public function test_members_only_see_their_own_messages(): void
    {
        $ann = $this->member('Ann');
        $ben = $this->member('Ben', 'youth', true);
        $message = MemberMessage::create(['sender_id' => $ann->id, 'recipient_type' => 'member', 'recipient_user_id' => $ben->id, 'recipient_label' => 'Ben', 'subject' => 'Secret', 'body' => 'Private']);

        $this->actingAs($this->member('Eve'))->get(route('youth.messages.show', $message))->assertNotFound();
        $this->delete(route('youth.messages.destroy', $message))->assertNotFound();

        // Deleting removes it only from the deleter's mailbox.
        $this->actingAs($ben)->delete(route('youth.messages.destroy', $message))->assertRedirect();
        $this->get(route('youth.messages'))->assertDontSee('Secret');
        $this->actingAs($ann)->get(route('youth.messages', ['folder' => 'sent']))->assertSee('Secret');
    }

    public function test_talent_pages_show_their_own_posts_and_matching_people(): void
    {
        Content::create(['type' => 'talent', 'talent_area' => 'music', 'title' => 'Choir auditions', 'slug' => 'choir-auditions', 'body' => 'x', 'status' => 'published', 'published_at' => now()->subDay()]);
        Content::create(['type' => 'talent', 'talent_area' => 'sports', 'title' => 'Netball league', 'slug' => 'netball-league', 'body' => 'x', 'status' => 'published', 'published_at' => now()->subDay()]);
        Content::create(['type' => 'talent', 'title' => 'Cooking showcase', 'slug' => 'cooking-showcase', 'body' => 'x', 'status' => 'published', 'published_at' => now()->subDay()]);

        $singer = $this->member('Sarah Singer', 'youth', true);
        $singer->youthProfile->update(['talents' => ['Singing', 'Guitar']]);
        $player = $this->member('Peter Player', 'youth', true);
        $player->youthProfile->update(['talents' => ['Football']]);
        $hiddenTeen = $this->member('Teen Singer', 'teen', true);
        $hiddenTeen->youthProfile->update(['talents' => ['Singing']]);

        $this->actingAs($this->member('Viewer'));
        $this->get(route('youth.talent', ['area' => 'music']))->assertOk()
            ->assertSee('Choir auditions')->assertDontSee('Netball league')
            ->assertSee('Sarah Singer')->assertDontSee('Peter Player')->assertDontSee('Teen Singer')
            ->assertSee('Share your talent');
        $this->get(route('youth.talent', ['area' => 'sports']))->assertOk()->assertSee('Netball league')->assertSee('Peter Player')->assertDontSee('Sarah Singer');
        $this->get(route('youth.talent', ['area' => 'other']))->assertOk()->assertSee('Cooking showcase');
        $this->get(route('youth.talent', ['area' => 'nonsense']))->assertOk()->assertSee('Choir auditions');

        // Teens see the posts but no member profiles.
        $this->actingAs($this->member('Young Teen', 'teen'))->get(route('youth.talent', ['area' => 'music']))
            ->assertOk()->assertSee('Choir auditions')->assertDontSee('Sarah Singer');
    }

    public function test_profile_shows_a_professional_overview(): void
    {
        $user = $this->member('Grace Akello', 'youth', true);

        $this->actingAs($user)->get(route('youth.profile'))
            ->assertOk()
            ->assertSee('Grace Akello')
            ->assertSee('In the Youth Directory')
            ->assertSee('Profile strength')
            ->assertSee('Member since')
            ->assertSee('Football')
            ->assertDontSee($user->email);
    }

    public function test_members_can_add_and_edit_their_phone_on_the_profile(): void
    {
        $user = $this->member('Peter Okello');
        $dioceseId = (int) \App\Support\ChurchOfUgandaDioceses::options()->first()->id;
        $form = ['date_of_birth' => now()->subYears(22)->format('Y-m-d'), 'diocese_id' => $dioceseId];

        $this->actingAs($user)->get(route('youth.profile'))->assertOk()->assertSee('name="phone"', false);

        $this->put(route('youth.profile.update'), $form + ['phone' => '0772 123456'])->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->phone);
        $this->assertNull($user->fresh()->phone_verified_at);

        $this->put(route('youth.profile.update'), $form + ['phone' => '0701 234567'])->assertSessionHasNoErrors();
        $changed = $user->fresh()->phone;
        $this->assertNotNull($changed);

        $this->put(route('youth.profile.update'), $form + ['phone' => 'not a phone'])->assertSessionHasErrors('phone');
        $this->assertSame($changed, $user->fresh()->phone);

        // A verified number is not changed from the profile form.
        $user->forceFill(['phone_verified_at' => now()])->save();
        $this->get(route('youth.profile'))->assertOk()->assertDontSee('name="phone"', false)->assertSee('Change number');
        $this->put(route('youth.profile.update'), $form + ['phone' => '0772 999999'])->assertSessionHasNoErrors();
        $this->assertSame($changed, $user->fresh()->phone);
    }

    public function test_message_the_team_opens_a_full_compose_page(): void
    {
        $this->actingAs($this->member('Ann'));

        $this->get(route('youth.messages.compose', ['to' => 'team', 'subject' => 'Camp question']))->assertOk()
            ->assertSee('New message')
            ->assertSee('<option value="team" selected>Youth ministry team</option>', false)
            ->assertSee('value="Camp question"', false)
            ->assertSee('name="_form" value="compose_page"', false)
            ->assertSee('class="mail-compose active"', false);

        // A failed send comes back to the page with what was written.
        $this->from(route('youth.messages.compose', ['to' => 'team']))
            ->post(route('youth.messages.store'), ['_form' => 'compose_page', 'to' => 'team', 'subject' => '', 'body' => 'Keep this text'])
            ->assertRedirect(route('youth.messages.compose', ['to' => 'team']));
        $this->get(route('youth.messages.compose', ['to' => 'team']))->assertSee('Keep this text');

        $this->post(route('youth.messages.store'), ['_form' => 'compose_page', 'to' => 'team', 'subject' => 'Camp question', 'body' => 'When is it?'])
            ->assertRedirect(route('youth.messages', ['folder' => 'sent']));
    }

    public function test_reply_opens_the_compose_page_with_the_original_quoted(): void
    {
        $ann = $this->member('Ann', 'youth', true);
        $ben = $this->member('Ben', 'youth', true);
        $this->actingAs($ann)->post(route('youth.messages.store'), ['to' => 'member:'.$ben->id, 'subject' => 'Worship team', 'body' => 'Would you like to join us?']);
        $message = \App\Models\MemberMessage::query()->firstOrFail();

        $this->actingAs($ben)->get(route('youth.messages.show', $message))
            ->assertSee(route('youth.messages.compose', ['reply' => $message->id]), false);

        $this->get(route('youth.messages.compose', ['reply' => $message->id]))->assertOk()
            ->assertSee('value="Re: Worship team"', false)
            ->assertSee('name="to" value="member:'.$ann->id.'"', false)
            ->assertSee('name="reply_to_id" value="'.$message->id.'"', false)
            ->assertSee('Would you like to join us?');

        // Someone who did not receive the message cannot reply to it or read it this way.
        $this->actingAs($this->member('Eve', 'youth', true))->get(route('youth.messages.compose', ['reply' => $message->id]))->assertOk()
            ->assertDontSee('Would you like to join us?')->assertDontSee('name="reply_to_id" value="'.$message->id.'"', false);
    }

    public function test_directory_and_event_message_buttons_open_the_compose_page(): void
    {
        $listed = $this->member('Grace Listed', 'youth', true);
        $event = \App\Models\Event::query()->create(['title' => 'Youth Rally', 'slug' => 'youth-rally', 'starts_at' => now()->addWeek(), 'status' => 'published', 'contact_email' => 'rally@example.org']);
        $this->actingAs($this->member('Ann', 'youth', true));

        $this->get(route('youth.directory'))->assertOk()
            ->assertSee('href="'.e(route('youth.messages.compose', ['to' => 'member:'.$listed->id])).'"', false)
            ->assertDontSee('data-compose', false);

        $this->get(route('youth.messages.compose', ['to' => 'member:'.$listed->id]))->assertOk()
            ->assertSee('Grace Listed')->assertSee('Stays inside the portal.');

        $this->get(route('public.events.show', $event))->assertOk()
            ->assertSee(e(route('youth.messages.compose', ['to' => 'event:'.$event->id, 'subject' => 'Question about Youth Rally'])), false);
    }
}

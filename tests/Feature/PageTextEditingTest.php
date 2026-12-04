<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PageCard;
use App\Models\PageText;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageTextEditingTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithRole(string $role): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'is_active' => true]);

        return $user;
    }

    public function test_every_public_page_shows_its_default_text(): void
    {
        $this->get('/')->assertOk()->assertSee('Faith that fits')->assertSee('Connect. Grow. Serve.');
        $this->get(route('public.about'))->assertOk()->assertSee('About COU Youth');
        $this->get(route('public.events'))->assertOk()->assertSee('No upcoming events just now');
        $this->get(route('public.courses'))->assertOk()->assertSee('Courses to help you');
        $this->get(route('public.life-groups'))->assertOk()->assertSee('Life Groups: find your');
        $this->get(route('public.churches'))->assertOk()->assertSee('Find a church');
        $this->get(route('public.news'))->assertOk()->assertSee('Stories &amp;', false);
        $this->get(route('public.donate'))->assertOk()->assertSee('Support Youth Ministry');
    }

    public function test_super_admin_sees_every_field_with_its_current_text(): void
    {
        $this->actingAs($this->adminWithRole('super_admin'))
            ->get(route('admin.page-content.index', ['page' => 'about']))
            ->assertOk()
            ->assertSee('Page text')
            ->assertSee('name="texts[feature_6_body]"', false)
            ->assertSee('About COU Youth')
            ->assertSee('data-form-tabs', false)
            ->assertSee('role="tab"', false)
            ->assertDontSee('The larger boxes take simple HTML');
    }

    public function test_super_admin_can_change_and_reset_page_text(): void
    {
        $admin = $this->adminWithRole('super_admin');

        $this->actingAs($admin)
            ->put(route('admin.page-content.texts.update', 'home'), ['texts' => [
                'hero_title' => 'Walk with Jesus',
                'hero_intro' => "Line one\nLine two",
                'events_title' => 'Coming up', // unchanged: no override stored
            ]])
            ->assertRedirect(route('admin.page-content.index', ['page' => 'home']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('page_texts', ['page' => 'home', 'key' => 'hero_title', 'value' => 'Walk with Jesus', 'updated_by' => $admin->id]);
        $this->assertDatabaseMissing('page_texts', ['page' => 'home', 'key' => 'events_title']);

        $this->get('/')->assertSee('Walk with Jesus')->assertSee("Line one<br>\nLine two", false)->assertDontSee('Faith that fits');

        // An edited field offers a reset but no longer repeats the original wording under it.
        $this->actingAs($admin)->get(route('admin.page-content.index', ['page' => 'home']))
            ->assertSee('Go back to the original text')
            ->assertDontSee('Original: “', false);

        $this->actingAs($admin)
            ->put(route('admin.page-content.texts.update', 'home'), [
                'texts' => ['hero_title' => 'Walk with Jesus', 'hero_intro' => ''],
                'reset' => ['hero_title' => '1'],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, PageText::query()->where('page', 'home')->count());
        $this->get('/')->assertSee('Faith that fits');
    }

    public function test_page_text_is_escaped(): void
    {
        PageText::create(['page' => 'about', 'key' => 'hero_title', 'value' => '<script>alert(1)</script>']);

        $this->get(route('public.about'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_content_manager_can_manage_cards_but_not_page_text(): void
    {
        $manager = $this->adminWithRole('content_manager');

        $this->actingAs($manager)
            ->get(route('admin.page-content.index', ['page' => 'home']))
            ->assertOk()
            ->assertDontSee('name="texts[hero_title]"', false);

        $this->actingAs($manager)
            ->put(route('admin.page-content.texts.update', 'home'), ['texts' => ['hero_title' => 'Hacked']])
            ->assertForbidden();

        $this->assertDatabaseCount('page_texts', 0);

        $card = PageCard::create(['page' => 'home', 'title' => 'Camp', 'is_active' => true]);
        $this->actingAs($manager)
            ->put(route('admin.page-content.cards.update', $card), ['page' => 'home', 'title' => 'Youth Camp', 'is_active' => '1'])
            ->assertRedirect();
        $this->assertSame('Youth Camp', $card->refresh()->title);
    }

    public function test_unknown_page_returns_not_found(): void
    {
        $this->actingAs($this->adminWithRole('super_admin'))
            ->put(route('admin.page-content.texts.update', 'nope'), ['texts' => []])
            ->assertNotFound();
    }

    public function test_privacy_policy_is_listed_and_editable_without_slides_or_cards(): void
    {
        $this->actingAs($this->adminWithRole('super_admin'))
            ->get(route('admin.page-content.index', ['page' => 'privacy']))
            ->assertOk()
            ->assertSee('<option value="privacy" selected>Privacy Policy</option>', false)
            ->assertSee('name="texts[collect_body]"', false)
            ->assertSee('maxlength="6000"', false)
            ->assertSee('Information we collect')
            ->assertDontSee('Add Slide');
    }

    public function test_privacy_default_text_keeps_lists_bold_text_and_links(): void
    {
        config(['branding.support_email' => 'privacy@example.org']);

        $this->get(route('public.privacy'))
            ->assertOk()
            ->assertSee('<li><strong>Account details:</strong> your name', false)
            ->assertSee('<a href="'.route('account.delete').'">account deletion page</a>', false)
            ->assertSee('<a href="mailto:privacy@example.org">privacy@example.org</a>', false)
            ->assertSee('id="delete"', false);
    }

    public function test_privacy_defaults_are_written_in_html_not_stars(): void
    {
        foreach (config('page_content.pages.privacy.fields') as $key => $field) {
            $this->assertStringNotContainsString('**', (string) $field['default'], $key);
            $this->assertDoesNotMatchRegularExpression('/^- /m', (string) $field['default'], $key);
        }

        $this->actingAs($this->adminWithRole('super_admin'))
            ->get(route('admin.page-content.index', ['page' => 'privacy']))
            ->assertSee('&lt;strong&gt;Account details:&lt;/strong&gt;', false);
    }

    public function test_edited_privacy_html_keeps_safe_tags_and_removes_the_rest(): void
    {
        $this->actingAs($this->adminWithRole('super_admin'))
            ->put(route('admin.page-content.texts.update', 'privacy'), ['texts' => [
                'intro' => 'Effective 1 January 2027.',
                'rights_body' => '<p>Ask us <em>any</em> time.</p><ul><li><strong onclick="steal()">Copy</strong> of your data</li>'
                    .'<li>Corrections<script>alert(1)</script></li></ul>'
                    .'<p><a href="https://example.org/rights" style="color:red">Your rights</a> <a href="javascript:alert(1)">bad link</a>'
                    .' <span class="x">plain</span> <img src="x" onerror="alert(1)"></p>',
            ]])
            ->assertSessionHasNoErrors();

        $this->get(route('public.privacy'))
            ->assertOk()
            ->assertSee('Effective 1 January 2027.')
            ->assertSee('<p>Ask us <em>any</em> time.</p><ul><li><strong>Copy</strong> of your data</li><li>Corrections</li></ul>', false)
            ->assertSee('<a href="https://example.org/rights" rel="noopener noreferrer">Your rights</a> bad link plain', false);

        // Checked on the section itself: the page's own scripts use some of these words.
        $section = (string) \App\Support\PageText::rich('privacy.rights_body');
        foreach (['alert(1)', 'onclick', 'javascript:', '<img', '<span', 'style=', '<script'] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $section);
        }
    }

    public function test_older_saved_text_with_stars_and_dashes_still_shows_formatted(): void
    {
        $this->actingAs($this->adminWithRole('super_admin'))
            ->put(route('admin.page-content.texts.update', 'privacy'), ['texts' => [
                'rights_body' => "Ask us any time.\n\n- **Copy** of your data\n- Corrections",
            ]])
            ->assertSessionHasNoErrors();

        $this->get(route('public.privacy'))
            ->assertSee('<p>Ask us any time.</p><ul><li><strong>Copy</strong> of your data</li><li>Corrections</li></ul>', false);
    }

    public function test_long_privacy_sections_are_allowed_but_short_fields_keep_their_limit(): void
    {
        $admin = $this->adminWithRole('super_admin');

        $this->actingAs($admin)
            ->put(route('admin.page-content.texts.update', 'privacy'), ['texts' => ['collect_body' => str_repeat('a', 5000)]])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->put(route('admin.page-content.texts.update', 'privacy'), ['texts' => ['title' => str_repeat('a', 300)]])
            ->assertSessionHasErrors('texts.title');
    }
}

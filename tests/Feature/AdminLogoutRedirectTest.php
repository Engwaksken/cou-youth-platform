<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admins who sign out, or whose session ran out, end up on the website, never on /admin/login or an error page. */
class AdminLogoutRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cou_auth.admin_two_factor' => false, 'cou_auth.step_up.enabled' => false]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    /** Check CSRF tokens as in production (tests skip the check by default). */
    private function enforceCsrf(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_admin_logout_goes_to_the_website(): void
    {
        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk();

        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_logout_with_an_expired_session_goes_to_the_website_not_an_error_page(): void
    {
        $this->enforceCsrf();

        $this->actingAs($this->admin())->post(route('logout'), ['_token' => 'stale-token'])
            ->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_logout_when_already_signed_out_goes_to_the_website(): void
    {
        $this->post(route('logout'))->assertRedirect(route('home'));
    }

    public function test_admin_form_sent_after_the_session_ran_out_goes_to_the_website(): void
    {
        $this->enforceCsrf();

        $this->post(route('admin.content.store'), ['_token' => 'stale-token', 'title' => 'x'])
            ->assertRedirect(route('home'))
            ->assertSessionHas('success');
    }

    public function test_signed_out_admin_pages_never_send_people_to_admin_login(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertRedirect();
        $this->assertStringNotContainsString('/admin/login', (string) $response->headers->get('Location'));
    }

    public function test_api_expired_session_still_answers_json(): void
    {
        $this->enforceCsrf();

        $this->postJson(route('admin.content.store'), ['_token' => 'stale-token'])->assertStatus(419);
    }
}

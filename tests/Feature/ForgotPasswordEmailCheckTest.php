<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class ForgotPasswordEmailCheckTest extends TestCase
{
    use RefreshDatabase;

    private const MISSING = 'We could not find an account with this email address. Check it, or sign up.';

    public function test_web_forgot_password_says_when_no_account_has_the_email(): void
    {
        Mail::fake();

        $this->from(route('password.request'))->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors(['email' => self::MISSING])
            ->assertSessionHasInput('email', 'nobody@example.com');
        $this->assertSame(0, VerificationCode::query()->count());

        $this->followingRedirects()->from(route('password.request'))->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertSee(self::MISSING);
    }

    public function test_web_forgot_password_sends_the_code_to_a_known_email(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'grace@example.com']);

        $this->post(route('password.email'), ['email' => 'grace@example.com'])
            ->assertRedirect(route('password.reset.form', ['email' => 'grace@example.com']))
            ->assertSessionHas('success', 'A six-digit reset code has been sent to grace@example.com.');
        $this->assertTrue(VerificationCode::query()->where('user_id', $user->id)->where('purpose', 'password_reset')->exists());
    }

    public function test_app_reset_and_sign_in_codes_need_a_known_email(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'grace@example.com']);

        foreach (['/api/v1/auth/password/request', '/api/v1/auth/otp/request'] as $url) {
            $this->postJson($url, ['email' => 'nobody@example.com'])
                ->assertStatus(422)->assertJsonValidationErrors(['email' => self::MISSING]);
        }
        $this->assertSame(0, VerificationCode::query()->count());

        $this->postJson('/api/v1/auth/password/request', ['email' => 'grace@example.com'])->assertOk()
            ->assertJsonPath('message', 'A reset code has been sent to grace@example.com.');
        $this->postJson('/api/v1/auth/otp/request', ['email' => 'grace@example.com'])->assertOk()
            ->assertJsonPath('message', 'A sign-in code has been sent to grace@example.com.');
        $this->assertSame(2, VerificationCode::query()->where('user_id', $user->id)->count());
    }
}

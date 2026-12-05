<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Every HTTP error renders the one branded default error page. */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);

        Route::middleware('web')->group(function (): void {
            Route::get('/_test/abort/{code}', fn (int $code) => abort($code));
            Route::get('/_test/crash', fn () => throw new \RuntimeException('secret internal detail'));
        });
    }

    public function test_missing_page_shows_the_default_404_page(): void
    {
        $this->get('/this-page-does-not-exist')->assertNotFound()
            ->assertSee('We could not find that page')
            ->assertSee('Go to website');
    }

    public function test_each_error_status_gets_its_own_wording(): void
    {
        $expected = [
            403 => 'This page is not available for your account',
            419 => 'Your session has expired',
            429 => 'Please slow down a little',
            503 => 'We will be back shortly',
            418 => 'We could not understand that request', // unknown 4xx falls back
        ];

        foreach ($expected as $code => $text) {
            $this->get('/_test/abort/'.$code)->assertStatus($code)->assertSee($text)->assertSee('error-card', false);
        }
    }

    public function test_server_errors_hide_internal_details(): void
    {
        $this->get('/_test/crash')->assertStatus(500)
            ->assertSee('We hit an unexpected problem')
            ->assertSee('Try again')
            ->assertDontSee('secret internal detail');
    }
}

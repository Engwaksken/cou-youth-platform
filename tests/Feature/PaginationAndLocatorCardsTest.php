<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ChurchLocation;
use App\Models\Course;
use App\Models\OrganisationUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginationAndLocatorCardsTest extends TestCase
{
    use RefreshDatabase;

    private function churches(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $unit = OrganisationUnit::query()->create(['type' => 'local_church', 'name' => sprintf('Church %02d', $i), 'is_active' => true]);
            ChurchLocation::query()->create([
                'organisation_unit_id' => $unit->id,
                'address' => "Plot {$i}, Kampala",
                'service_times' => 'Sundays 8am',
                'phone' => '0772000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'latitude' => 0.31,
                'longitude' => 32.58,
            ]);
        }
    }

    public function test_page_numbers_show_without_depending_on_tailwind(): void
    {
        $this->churches(45);

        $this->get(route('public.churches', ['page' => 2]))
            ->assertOk()
            ->assertSee('<nav class="pager"', false)
            ->assertSee('<span class="pager-link is-current" aria-current="page">2</span>', false)
            ->assertSee('aria-label="Page 1"', false)
            ->assertSee('aria-label="Page 3"', false)
            ->assertSee('rel="next"', false)
            ->assertSee('rel="prev"', false)
            ->assertSee('of <strong>45</strong>', false)
            // Laravel's Tailwind view hides the numbers behind "hidden sm:flex".
            ->assertDontSee('sm:flex', false);
    }

    public function test_one_page_has_no_page_links(): void
    {
        Course::query()->create(['title' => 'Only Course', 'is_published' => true]);

        $this->get(route('public.courses'))->assertOk()->assertDontSee('<nav class="pager"', false);
    }

    public function test_church_cards_fold_away_times_and_contacts(): void
    {
        $this->churches(2);

        $response = $this->get(route('public.churches'))->assertOk();
        $html = $response->getContent();

        // Name and address stay visible; the rest is inside a closed <details>.
        $response->assertSee('Church 01')
            ->assertSee('Plot 1, Kampala')
            ->assertSee('<details class="church-more">', false)
            ->assertSee('Show times and contacts')
            ->assertSee('Expand all')
            ->assertSee('Collapse all');

        $this->assertSame(2, substr_count($html, '<details class="church-more">'));
        $this->assertStringNotContainsString('<details class="church-more" open', $html);

        $card = substr($html, strpos($html, 'Church 01'));
        $card = substr($card, 0, strpos($card, '</article>'));
        $folded = substr($card, strpos($card, '<details'));
        $this->assertStringContainsString('Sundays 8am', $folded);
        $this->assertStringContainsString('0772000001', $folded);
        $this->assertStringContainsString('View Map', $folded);
        $this->assertStringNotContainsString('Plot 1, Kampala', $folded, 'the address is not repeated inside');
    }
}

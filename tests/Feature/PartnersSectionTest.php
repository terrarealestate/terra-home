<?php

namespace Tests\Feature;

use App\Models\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartnersSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_partner_logos_render_on_home_and_about(): void
    {
        Partner::create(['name' => 'Bank of Kigali', 'logo' => 'images/partners/partner-1.svg', 'url' => 'https://example.com/bk']);
        Partner::create(['name' => 'Text Only Partner']);
        Partner::create(['name' => 'Hidden Partner', 'is_active' => false]);

        foreach (['/', '/about'] as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('We are Trusted by')
                ->assertSee('alt="Bank of Kigali"', false)
                ->assertSee('href="https://example.com/bk"', false)
                ->assertSee('Text Only Partner')
                ->assertDontSee('Hidden Partner');
        }
    }

    public function test_section_is_hidden_without_partners(): void
    {
        $this->get('/')->assertOk()->assertDontSee('We are Trusted by');
    }

    public function test_a_few_logos_stand_still_without_repeats(): void
    {
        foreach (range(1, 3) as $n) {
            Partner::create(['name' => "Partner {$n}"]);
        }

        $html = $this->get('/')->assertOk()->assertDontSee('is-moving')->getContent();

        $this->assertSame(3, substr_count($html, 'class="partner-logo"'));
    }

    public function test_moving_strip_repeats_logos_only_visually(): void
    {
        foreach (range(1, 5) as $n) {
            Partner::create(['name' => "Partner {$n}", 'logo' => 'images/partners/partner-1.svg', 'url' => "https://example.com/{$n}"]);
        }

        $html = $this->get('/')->assertOk()->assertSee('is-moving')->getContent();

        // 5 logos fill each half twice (10), and the track has two halves.
        $this->assertSame(20, substr_count($html, 'class="partner-logo"'));
        $this->assertSame(15, substr_count($html, 'class="is-copy" aria-hidden="true"'));
        $this->assertSame(15, preg_match_all('~href="https://example\.com/\d"[^>]*tabindex="-1"~', $html));
        $this->assertSame(1, substr_count($html, 'alt="Partner 1"'));
    }
}

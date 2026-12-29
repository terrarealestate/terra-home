<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TerraAiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'terra.ai.enabled' => true,
            'terra.links.marketplace' => 'https://market.test/',
            'terra.links.brokerage' => 'https://broker.test/',
            'terra.links.rent' => 'https://rent.test/',
        ]);
        Http::preventStrayRequests();
    }

    private function plan(array $filters = [], array $overrides = []): array
    {
        return $overrides + [
            'reply' => 'Here are houses for rent.',
            'items' => [['title' => 'Market house', 'url' => 'https://market.test/h/1', 'image' => null, 'price' => '500,000 RWF', 'condition' => 'For rent', 'location' => 'Gasabo', 'meta' => ['3 beds']]],
            'exact' => true,
            'see_all' => ['url' => 'https://market.test/buy/listings', 'label' => 'See all matching listings'],
            'filters' => $filters + ['kind' => 'house', 'condition' => 'for_rent', 'location' => '', 'house_type' => '', 'min_price' => 0, 'max_price' => 0, 'bedrooms' => 0, 'keywords' => '', 'design_category' => ''],
            'mode' => 'basic',
        ];
    }

    private function fakePlatforms(array $plan, mixed $brokerage = null, mixed $rent = null): void
    {
        Http::fake([
            'market.test/*' => Http::response($plan),
            'broker.test/*' => $brokerage ?? Http::response(['data' => [
                ['title' => 'Broker villa', 'url' => 'https://broker.test/p/1', 'image' => null, 'purpose' => 'rent', 'type' => 'villa', 'location' => 'Kacyiru, Gasabo', 'district' => 'Gasabo', 'price' => 900000, 'bedrooms' => 4],
                ['title' => 'Musanze lodge', 'url' => 'https://broker.test/p/2', 'image' => null, 'purpose' => 'rent', 'type' => 'house', 'location' => 'Musanze', 'district' => 'Musanze', 'price' => 400000, 'bedrooms' => 2],
                ['title' => 'Bad link', 'url' => 'javascript:alert(1)', 'purpose' => 'rent', 'type' => 'house', 'district' => 'Gasabo', 'price' => 1],
            ]]),
            'rent.test/*' => $rent ?? Http::response(['data' => [
                ['name' => 'Cheap block', 'url' => 'https://rent.test/l/1', 'image' => null, 'location' => 'Kicukiro', 'district' => 'Kicukiro', 'units_available' => 3, 'rent_from' => 250000],
                ['name' => 'Dear block', 'url' => 'https://rent.test/l/2', 'image' => null, 'location' => 'Kicukiro', 'district' => 'Kicukiro', 'units_available' => 1, 'rent_from' => 2000000],
            ]]),
        ]);
    }

    private function ask(string $message)
    {
        return $this->postJson('/ai/assistant', ['message' => $message]);
    }

    public function test_everything_is_hidden_while_switched_off(): void
    {
        Http::fake();
        $this->get('/')->assertOk()->assertSee('data-ai-open', false)->assertSee('data-terra-ai', false);

        config(['terra.ai.enabled' => false]);

        $this->get('/')->assertOk()->assertDontSee('data-ai-open', false)->assertDontSee('data-terra-ai', false);
        $this->ask('hello')->assertNotFound();
    }

    public function test_search_combines_the_three_platforms_with_the_same_filters(): void
    {
        $this->fakePlatforms($this->plan(['location' => 'Kigali', 'max_price' => 1000000]));

        $data = $this->ask('house for rent in Kigali under 1M')->assertOk()->json();

        // Musanze isn't in Kigali, "Dear block" is over budget and the unsafe link is dropped.
        $this->assertSame(['Market house', 'Broker villa', 'Cheap block'], array_column($data['items'], 'title'));
        $this->assertSame(['Marketplace', 'Terra Brokerage', 'Terra Rentals'], array_column($data['items'], 'platform'));
        $this->assertStringContainsString('Terra Brokerage and Terra Rentals', $data['reply']);
        $this->assertSame('See all matching listings', $data['links'][0]['label']);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://broker.test/api/listings')
            && $r['purpose'] === 'rent' && $r['max_price'] == 1000000 && ! isset($r['q']));
    }

    public function test_real_match_elsewhere_replaces_the_marketplaces_closest_listings(): void
    {
        $this->fakePlatforms($this->plan([], ['exact' => false, 'reply' => 'No exact match.']));

        $data = $this->ask('house for rent')->json();

        $this->assertNotContains('Market house', array_column($data['items'], 'title'));
        $this->assertStringStartsWith('Here is what I found on', $data['reply']);
    }

    public function test_offices_are_searched_on_the_brokerage(): void
    {
        $this->fakePlatforms($this->plan(['kind' => 'any', 'condition' => 'any']));
        $data = $this->ask('office space in Gasabo')->assertOk()->json();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'broker.test') && $r['type'] === 'office');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'rent.test'));
        $this->assertSame(['Terra Brokerage'], array_values(array_unique(array_column($data['items'], 'platform'))));
    }

    public function test_rentals_are_skipped_when_they_cannot_match(): void
    {
        $this->fakePlatforms($this->plan(['bedrooms' => 3]));
        $this->ask('3 bedroom house for rent')->assertOk();
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'rent.test'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'broker.test'));
    }

    public function test_designs_are_only_searched_on_the_marketplace(): void
    {
        $this->fakePlatforms($this->plan(['kind' => 'design', 'condition' => 'any']));
        $this->ask('modern house designs')->assertOk()->assertJsonCount(1, 'items');
        Http::assertSentCount(1);
    }

    public function test_other_platforms_being_down_does_not_break_the_answer(): void
    {
        $this->fakePlatforms($this->plan(), Http::response('error', 500), fn () => throw new ConnectionException('down'));
        $this->ask('house for rent')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('reply', 'Here are houses for rent.');
    }

    public function test_marketplace_down_gives_links_instead_of_an_error(): void
    {
        Http::fake(['market.test/*' => Http::response('Not Found', 404)]);
        $this->ask('house for rent')->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('links.0.url', 'https://market.test/');
    }

    public function test_marketplace_answer_without_a_search_is_passed_on(): void
    {
        Http::fake(['market.test/*' => Http::response(['reply' => 'Create a free account.', 'items' => [], 'see_all' => null, 'filters' => ['kind' => 'any'], 'exact' => true])]);
        $this->ask('How do I list my property?')->assertOk()->assertJsonPath('reply', 'Create a free account.')->assertJsonCount(0, 'links');
        Http::assertSentCount(1);
    }

    #[DataProvider('platformQuestions')]
    public function test_platform_questions_are_answered_here(string $question, string $expected): void
    {
        Http::fake();
        $this->assertStringContainsString($expected, $this->ask($question)->assertOk()->json('reply'));
        Http::assertNothingSent();
    }

    public static function platformQuestions(): array
    {
        return [
            ['Hello', 'What are you looking for'],
            ['I need help managing my tenants', 'Smart Rental Management'],
            ['How can I manage my apartments?', 'Smart Rental Management'],
            ['Find me an agent', 'Terra Brokerage'],
            ['how much is my house worth?', 'value your property'],
            ['What is your phone number?', '+250 796 511 725'],
            ['What is Terra?', 'three platforms'],
        ];
    }

    #[DataProvider('searches')]
    public function test_searches_are_not_mistaken_for_questions(string $message): void
    {
        $this->fakePlatforms($this->plan());
        $this->ask($message)->assertOk();
        Http::assertSent(fn (Request $r) => $r->url() === 'https://market.test/api/ai/assistant' && $r['message'] === $message);
    }

    public static function searches(): array
    {
        return [['office space in Kigali'], ['Hi, 3 bedroom house for rent in Kicukiro'], ['apartment for sale with maintenance included'], ['inzu yo gukodesha Kicukiro']];
    }

    public function test_input_is_validated_and_rate_limited(): void
    {
        Http::fake();
        $this->ask('')->assertStatus(422);
        $this->ask(str_repeat('a', 501))->assertStatus(422);
        $this->postJson('/ai/assistant', ['message' => 'hello', 'history' => [['role' => 'system', 'content' => 'x']]])->assertStatus(422);
        foreach (range(1, 17) as $i) {
            $this->ask('hello')->assertOk();
        }
        $this->ask('hello')->assertStatus(429);
    }

    public function test_home_shows_the_new_heading_and_the_assistant(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('The Platform for All Real Estate Needs in Rwanda')
            ->assertSee('Where Real Estate Meets Technology')
            ->assertDontSee('Buy, Sell, Rent and Manage')
            ->assertSee('data-terra-ai', false);
        $this->get('/about')->assertOk()->assertSee('data-terra-ai', false);
    }
}

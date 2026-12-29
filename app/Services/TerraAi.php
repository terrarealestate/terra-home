<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Terra AI: one assistant for every Terra platform.
 *
 * - Questions about rental management, brokerage or Terra itself are answered here.
 * - Property searches go to the marketplace assistant, which understands the sentence
 *   and returns listings plus the filters it used. The same filters are then used to
 *   search the brokerage and rental platforms.
 *
 * Listings always come from the platforms, never from this class. A platform that is
 * down (or not updated yet) is skipped and the others still answer.
 */
class TerraAi
{
    private const KIGALI = ['gasabo', 'kicukiro', 'nyarugenge'];

    public function __construct(private MarketplaceClient $marketplace) {}

    /**
     * @param  array<int, array{role: string, content: string}>  $history  earlier turns, oldest first
     * @return array{reply: string, items: array<int, array<string, mixed>>, links: array<int, array{label: string, url: string}>}
     */
    public function respond(string $message, array $history = []): array
    {
        return $this->platformAnswer(Str::lower($message)) ?? $this->search($message, $history);
    }

    // ── Questions about the platforms ───────────────────────────────────────

    /** @return array{reply: string, items: array, links: array}|null null when it is a property search */
    private function platformAnswer(string $text): ?array
    {
        $links = config('terra.links');
        $contact = config('terra.contact');
        $brokerage = rtrim($links['brokerage'], '/');

        // "2 bedroom … under 600k", "house for rent in Gasabo" are searches, never questions.
        if (preg_match('/\d+\s*(bed|bd|br)|\b(under|below|for rent|for sale|to rent|to buy)\b/', $text)) {
            return null;
        }

        return match (true) {
            (bool) preg_match('/^(hi|hello|hey|muraho|mwaramutse|mwiriwe|bonjour|salut|good (morning|afternoon|evening))\b[\s\w]{0,15}[!.?]*$/', $text) => $this->answer(
                'Hello! I can find property for you, or point you to the right Terra service. What are you looking for?'
            ),
            (bool) preg_match('/\b(tenants?|landlords?|abapangayi|rental management|rent collection|collect(ing)? rent|property management|maintenance|manage\b.*\b(rentals?|buildings?|units?|propert(y|ies)|houses?|apartments?))\b/', $text) => $this->answer(
                'Terra Smart Rental Management is for that. You can run your buildings, units and tenants from one dashboard, including leases, rent collection and maintenance.',
                ['Open rental management' => $links['rent']]
            ),
            (bool) preg_match('/\b(valuations?|value my|my\b.*\bworth)\b/', $text) => $this->answer(
                'Terra Brokerage can value your property. Send the details and the team will get back to you.',
                ['Request a valuation' => $brokerage.'/valuation']
            ),
            (bool) preg_match('/\b(agents?|brokers?|brokerage|abakomisiyoneri|umukomisiyoneri)\b/', $text) => $this->answer(
                'Terra Brokerage has agents who guide you through buying, selling or renting, from the first viewing to the signed contract.',
                ['Find an agent' => $brokerage.'/agents', 'Visit Terra Brokerage' => $links['brokerage']]
            ),
            (bool) preg_match('/\b(contact|support|whatsapp|phone|call you|email|opening hours|working hours|your office)\b/', $text) => $this->answer(
                "You can reach the Terra team on {$contact['phone']} or {$contact['email']}. We are open {$contact['hours']}.",
                ['Chat on WhatsApp' => $contact['whatsapp'], 'Contact page' => route('contact')]
            ),
            (bool) preg_match('/\b(what is terra|what does terra|about terra|terra (platforms?|services?)|your services|what (can|do) you do|which platform)\b/', $text) => $this->answer(
                'Terra has three platforms: the Marketplace to buy, rent or list property, Smart Rental Management for owners and tenants, and Terra Brokerage with professional agents.',
                ['Marketplace' => $links['marketplace'], 'Rental management' => $links['rent'], 'Brokerage' => $links['brokerage']]
            ),
            default => null,
        };
    }

    /** @param array<string, string> $links label => url */
    private function answer(string $reply, array $links = [], array $items = []): array
    {
        return [
            'reply' => $reply,
            'items' => $items,
            'links' => collect($links)->map(fn ($url, $label) => ['label' => $label, 'url' => $url])->values()->all(),
        ];
    }

    // ── Property search ─────────────────────────────────────────────────────

    private function search(string $message, array $history): array
    {
        $links = config('terra.links');
        $plan = $this->askMarketplace($message, $history);

        if ($plan === null) {
            return $this->answer(
                'I cannot search the listings right now. Please try again in a moment, or browse them directly.',
                ['Browse the marketplace' => $links['marketplace'], 'Browse brokerage properties' => rtrim($links['brokerage'], '/').'/properties']
            );
        }

        $items = $this->cards($plan['items'] ?? [], 'Marketplace', 6);
        $reply = Str::limit(trim((string) ($plan['reply'] ?? '')), 700);
        $more = [];
        if ($seeAll = $this->marketplace->safeUrl(Arr::get($plan, 'see_all.url'))) {
            $more[(string) Arr::get($plan, 'see_all.label', 'See all')] = $seeAll;
        }

        // 'see_all' is only sent when the marketplace treated the message as a search.
        if (isset($plan['see_all']) && is_array($plan['filters'] ?? null)) {
            // Only the brokerage lists offices and shops as a type; the marketplace doesn't recognise the words.
            if (($plan['filters']['kind'] ?? 'any') === 'any' && preg_match('/\b(office|commercial|shop|retail)/i', $message, $m)) {
                $plan['filters']['house_type'] = Str::lower($m[1]) === 'office' ? 'office' : 'commercial';
                $plan['exact'] = false;
            }
            $others = $this->searchOthers($plan['filters']);

            if ($others !== []) {
                $names = implode(' and ', array_unique(array_column($others, 'platform')));
                if ($items === [] || ($plan['exact'] ?? true) === false) {
                    // The marketplace had no real match but another platform does.
                    $items = $others;
                    $reply = "Here is what I found on {$names}.";
                    $more = [];
                } else {
                    $items = array_merge($items, $others);
                    $reply .= " I also found matches on {$names}.";
                }
            }
        }

        return $this->answer($reply, $more, $items);
    }

    private function askMarketplace(string $message, array $history): ?array
    {
        try {
            $response = Http::acceptJson()->connectTimeout(4)->timeout(config('terra.ai.timeout', 20))
                ->post(rtrim(config('terra.links.marketplace'), '/').'/api/ai/assistant', ['message' => $message, 'history' => $history]);

            if ($response->successful() && is_array($response->json()) && filled($response->json('reply'))) {
                return $response->json();
            }
            Log::warning('Terra AI: marketplace returned '.$response->status());
        } catch (Throwable $e) {
            Log::warning('Terra AI: marketplace unreachable: '.$e->getMessage());
        }

        return null;
    }

    /** Searches brokerage and rentals together, using the filters the marketplace understood. */
    private function searchOthers(array $f): array
    {
        $kind = $f['kind'] ?? 'any';
        $condition = $f['condition'] ?? 'any';
        $location = trim((string) ($f['location'] ?? ''));
        $houseType = Str::lower(trim((string) ($f['house_type'] ?? '')));
        $keywords = trim((string) ($f['keywords'] ?? ''));
        $bedrooms = (int) ($f['bedrooms'] ?? 0);
        $max = (float) ($f['max_price'] ?? 0);
        $min = (float) ($f['min_price'] ?? 0);

        if ($kind === 'design') {
            return []; // only the marketplace sells designs
        }

        // Listings store the district, so "Kigali" means its three districts.
        $inKigali = in_array(Str::lower($location), ['kigali', 'kigali city'], true);
        $place = $inKigali ? '' : $location;
        $here = fn (array $i) => ! $inKigali || in_array(Str::lower((string) ($i['district'] ?? '')), self::KIGALI, true);

        $brokerage = array_filter([
            'q' => $keywords !== '' ? $keywords : $place,
            'district' => $keywords !== '' ? $place : '',
            'type' => $kind === 'land' ? 'land' : $houseType,
            'purpose' => ['for_rent' => 'rent', 'for_sale' => 'sale'][$condition] ?? null,
            'min_price' => $min,
            'max_price' => $max,
            'bedrooms' => $bedrooms,
        ]);

        // Rental listings are whole buildings: they can't be matched on bedrooms, type or keywords.
        $useRentals = $kind !== 'land' && $condition !== 'for_sale' && $bedrooms === 0 && $keywords === ''
            && in_array($houseType, ['', 'apartment'], true);

        $timeout = 5;
        $get = fn (Pool $pool, string $name, string $url, array $query) => $pool->as($name)
            ->acceptJson()->connectTimeout(3)->timeout($timeout)->get($url, $query);

        try {
            $responses = Http::pool(fn (Pool $pool) => array_filter([
                $get($pool, 'brokerage', rtrim(config('terra.links.brokerage'), '/').'/api/listings', $brokerage),
                $useRentals ? $get($pool, 'rent', rtrim(config('terra.links.rent'), '/').'/api/v1/listings', array_filter(['available' => 1, 'q' => $place])) : null,
            ]));
        } catch (Throwable $e) {
            Log::warning('Terra AI: other platforms unreachable: '.$e->getMessage());

            return [];
        }

        $found = $this->rows($responses['brokerage'] ?? null)
            // The endpoint's type filter is exact; land must not show up in a house search.
            ->reject(fn (array $i) => $kind === 'house' && ($i['type'] ?? '') === 'land')
            ->filter($here)
            ->map(fn (array $i) => [
                'title' => $i['title'] ?? '',
                'url' => $i['url'] ?? null,
                'image' => $i['image'] ?? null,
                'price' => $this->price($i['price'] ?? null, ($i['purpose'] ?? '') === 'rent' ? ' / month' : ''),
                'condition' => ($i['purpose'] ?? '') === 'rent' ? 'For rent' : 'For sale',
                'location' => $i['location'] ?? '',
                'meta' => array_filter([Str::headline((string) ($i['type'] ?? '')), ($i['bedrooms'] ?? 0) > 0 ? $i['bedrooms'].' bedrooms' : null]),
            ]);

        $rentals = $this->rows($responses['rent'] ?? null)
            ->filter($here)
            ->filter(function (array $i) use ($min, $max) {
                $rent = $i['rent_from'] ?? null;

                return ($max <= 0 && $min <= 0) || ($rent !== null && ($max <= 0 || $rent <= $max) && $rent >= $min);
            })
            ->map(fn (array $i) => [
                'title' => $i['name'] ?? '',
                'url' => $i['url'] ?? null,
                'image' => $i['image'] ?? null,
                'price' => ($i['rent_from'] ?? null) !== null ? 'From '.$this->price($i['rent_from'], ' / month') : '',
                'condition' => 'For rent',
                'location' => $i['location'] ?? '',
                'meta' => [($i['units_available'] ?? 0).' available'],
            ]);

        return array_merge(
            $this->cards($found->values()->all(), 'Terra Brokerage', 3),
            $this->cards($rentals->values()->all(), 'Terra Rentals', 3),
        );
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    private function rows(mixed $response): \Illuminate\Support\Collection
    {
        // A pool returns the exception itself when a platform can't be reached.
        $rows = $response instanceof Response && $response->successful() ? $response->json('data') : null;

        return collect(is_array($rows) ? $rows : [])->filter(fn ($i) => is_array($i));
    }

    /** Keeps only what the panel shows, with http(s) links only. */
    private function cards(mixed $items, string $platform, int $limit): array
    {
        return collect(is_array($items) ? $items : [])
            ->filter(fn ($i) => is_array($i))
            ->map(fn (array $i) => [
                'platform' => $platform,
                'title' => (string) ($i['title'] ?? ''),
                'url' => $this->marketplace->safeUrl($i['url'] ?? null),
                'image' => $this->marketplace->safeUrl($i['image'] ?? null),
                'price' => (string) ($i['price'] ?? ''),
                'condition' => (string) ($i['condition'] ?? ''),
                'location' => (string) ($i['location'] ?? ''),
                'meta' => array_values(array_filter((array) ($i['meta'] ?? []), 'is_scalar')),
            ])
            ->filter(fn (array $i) => $i['title'] !== '' && $i['url'] !== null)
            ->take($limit)->values()->all();
    }

    private function price(mixed $amount, string $suffix = ''): string
    {
        return is_numeric($amount) && $amount > 0 ? 'RWF '.number_format((float) $amount).$suffix : 'Price on request';
    }
}

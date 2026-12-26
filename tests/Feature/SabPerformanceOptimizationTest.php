<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemObservation;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Models\SeoValueSource;
use App\Models\TradeListing;
use App\Models\TradeUser;
use App\Services\Seo\SabCalculatorCatalogService;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabRotCalculatorSyncService;
use App\Services\Seo\SabSitemapBuilder;
use App\Services\Seo\SabValueChangesService;
use App\Support\TradeIndexEligibility;
use Carbon\Carbon;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\Concerns\CreatesTradeTables;
use Tests\TestCase;

class SabPerformanceOptimizationTest extends TestCase
{
    use CreatesSabWikiTables;
    use CreatesTradeTables;

    private SeoSite $site;

    private SeoGame $game;

    private SeoValueSource $source;

    /** @var list<string> */
    private array $historyFilesToClean = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['sab.hosts.www' => 'www.sabex.lab']);
        Cache::flush();
        $this->createSeoTables();
        $this->createTradeTables();

        $this->site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => [],
        ]);
        $this->game = SeoGame::query()->create([
            'seo_site_id' => $this->site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);
        $this->source = SeoValueSource::query()->create([
            'slug' => SabRotCalculatorSyncService::SOURCE_SLUG,
            'name' => 'Rot Rocks Calculator',
            'url' => 'https://rot.rocks/trading/calculator',
            'parser_type' => 'json_api',
            'priority' => 80,
            'is_primary_source' => false,
            'enabled' => true,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->historyFilesToClean as $path) {
            File::delete($path);
        }
        $this->historyFilesToClean = [];
        File::deleteDirectory(SabCalculatorCatalogService::rootPath());
        parent::tearDown();
    }

    public function test_product_page_does_not_query_seo_item_observations(): void
    {
        $item = $this->seedItem('perf-item', 'Perf Item', 100);
        $base = SeoItemVariant::query()->create([
            'seo_item_id' => $item->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);
        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $base->id,
            'seo_value_source_id' => $this->source->id,
            'value_raw' => '100',
            'value_normalized' => 100,
            'currency' => 'ROBUX',
        ]);
        $this->insertObservation($base->id, now()->subDays(2), 80);
        $this->insertObservation($base->id, now()->subDay(), 100);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->get('http://www.sabex.lab/products/perf-item');
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $response->assertOk();
        $obsQueries = array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'seo_item_observations'));
        $this->assertSame([], array_values($obsQueries), 'Product page should not query seo_item_observations.');
    }

    public function test_value_changes_derives_windows_once_and_caches_subsequent_requests(): void
    {
        $this->travelTo(Carbon::parse('2026-12-24 12:00:00'));

        $alpha = $this->seedItem('perf-alpha', 'Perf Alpha', 200);
        $beta = $this->seedItem('perf-beta', 'Perf Beta', 50);

        $alphaBase = SeoItemVariant::query()->create([
            'seo_item_id' => $alpha->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);
        $betaBase = SeoItemVariant::query()->create([
            'seo_item_id' => $beta->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);

        // Within 7 days: Alpha rises +100, Beta drops -30.
        $this->insertObservation($alphaBase->id, now()->subDays(3), 100);
        $this->insertObservation($alphaBase->id, now()->subDays(1), 200);
        $this->insertObservation($betaBase->id, now()->subDays(4), 80);
        $this->insertObservation($betaBase->id, now()->subDays(2), 50);

        // Older than 7 days, within 30 days: Beta rises +40.
        $this->insertObservation($betaBase->id, now()->subDays(20), 40);
        $this->insertObservation($betaBase->id, now()->subDays(15), 80);

        $this->writeHistory('perf-alpha', $alphaBase->id, [
            ['date' => '2026-12-23', 'value' => 190],
            ['date' => '2026-12-24', 'value' => 200],
        ]);
        $this->writeHistory('perf-beta', $betaBase->id, [
            ['date' => '2026-12-23', 'value' => 60],
            ['date' => '2026-12-24', 'value' => 50],
        ]);

        $service = app(SabValueChangesService::class);
        $all7 = $service->changes(7, null, 'recent');
        $up7 = $service->changes(7, 'up', 'recent');
        $down7 = $service->changes(7, 'down', 'recent');
        $biggest7 = $service->changes(7, null, 'biggest');

        $this->assertCount(2, $all7);
        $this->assertSame(['perf-alpha'], array_column($up7, 'itemSlug'));
        $this->assertSame(['perf-beta'], array_column($down7, 'itemSlug'));
        $this->assertSame(['perf-alpha', 'perf-beta'], array_column($biggest7, 'itemSlug'));

        [$gainers7, $losers7] = $service->topMoverSummaries(7, 5);
        $this->assertSame(['perf-alpha'], array_column($gainers7, 'itemSlug'));
        $this->assertSame(['perf-beta'], array_column($losers7, 'itemSlug'));

        [$gainers1, $losers1] = $service->topMoverSummaries(1, 5);
        $this->assertSame(['perf-alpha'], array_column($gainers1, 'itemSlug'));
        $this->assertSame(['perf-beta'], array_column($losers1, 'itemSlug'));

        Cache::flush();
        app()->forgetInstance(SabValueChangesService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $first = $this->get('http://www.sabex.lab/value-changes');
        $coldQueries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $first->assertOk();
        $coldObsQueries = array_filter($coldQueries, static fn (string $sql): bool => str_contains($sql, 'seo_item_observations') && ! str_contains($sql, 'pragma') && ! str_contains($sql, 'sqlite_master'));
        $coldItemQueries = array_filter($coldQueries, static fn (string $sql): bool => str_contains($sql, 'from "seo_items"') || str_contains($sql, 'from `seo_items`'));
        $this->assertLessThanOrEqual(4, count($coldObsQueries), 'Cold /value-changes should run at most 4 observation queries.');
        $this->assertLessThanOrEqual(3, count($coldItemQueries), 'Cold /value-changes should batch SeoItem enrichment queries.');

        app()->forgetInstance(SabValueChangesService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $second = $this->get('http://www.sabex.lab/value-changes');
        $warmQueries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $second->assertOk();
        $warmObsQueries = array_filter($warmQueries, static fn (string $sql): bool => str_contains($sql, 'seo_item_observations') && ! str_contains($sql, 'pragma') && ! str_contains($sql, 'sqlite_master'));
        $this->assertSame([], array_values($warmObsQueries), 'Warm /value-changes should hit cache with zero observation queries.');

        SabValueChangesService::forgetCache($this->game->id);
        $this->assertFalse(Cache::has('sab:value-changes:v1:window:'.$this->game->id.':7:2026-12-24'));
    }

    public function test_profile_sitemap_batches_eligibility_and_matches_single_user_check(): void
    {
        $users = collect();
        for ($i = 1; $i <= 15; $i++) {
            $users->push(TradeUser::query()->create([
                'roblox_sub' => (string) (90000 + $i),
                'roblox_user_id' => 90000 + $i,
                'username' => 'sitemap_user_'.$i,
                'display_name' => 'Sitemap User '.$i,
                'avatar_url' => '',
                'account_status' => $i === 14 ? 'suspended' : TradeUser::STATUS_ACTIVE,
                'profile_visibility' => $i === 15 ? 'private' : TradeUser::VISIBILITY_PUBLIC,
                'moderation_status' => $i === 13 ? TradeUser::MODERATION_RESTRICTED : 'clear',
                'last_login_at' => now(),
            ]));
        }

        // User 1: 3 completed as owner -> eligible
        for ($i = 0; $i < 3; $i++) {
            $this->seedListing($users[0]->id, null, TradeListing::STATUS_COMPLETED);
        }
        // User 2: 2 completed as owner + 3 open -> eligible (2+3 >= 5)
        for ($i = 0; $i < 2; $i++) {
            $this->seedListing($users[1]->id, null, TradeListing::STATUS_COMPLETED);
        }
        for ($i = 0; $i < 3; $i++) {
            $this->seedListing($users[1]->id, null, TradeListing::STATUS_OPEN);
        }
        // User 3: 3 completed as counterparty -> eligible
        for ($i = 0; $i < 3; $i++) {
            $this->seedListing($users[11]->id, $users[2]->id, TradeListing::STATUS_COMPLETED);
        }
        // User 4: 2 self-trades (owner == counterparty) -> only counts as 2 completed -> NOT eligible
        for ($i = 0; $i < 2; $i++) {
            $this->seedListing($users[3]->id, $users[3]->id, TradeListing::STATUS_COMPLETED);
        }
        // User 5: 4 open only -> NOT eligible
        for ($i = 0; $i < 4; $i++) {
            $this->seedListing($users[4]->id, null, TradeListing::STATUS_OPEN);
        }

        $expectedLocs = $users
            ->filter(fn (TradeUser $user): bool => TradeIndexEligibility::isEligible($user))
            ->map(fn (TradeUser $user): string => rtrim(app(SabRenderService::class)->publicWwwOrigin(), '/').$user->profilePath())
            ->sort()
            ->values()
            ->all();

        $this->assertCount(4, $expectedLocs);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = app(SabSitemapBuilder::class)->profileUrls(1);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $actualLocs = collect($rows)->pluck('loc')->sort()->values()->all();
        $this->assertSame($expectedLocs, $actualLocs);
        $dataQueries = array_filter(
            $queries,
            static fn (string $sql): bool => ! str_contains($sql, 'pragma') && ! str_contains($sql, 'sqlite_master') && ! str_contains($sql, 'information_schema'),
        );
        $this->assertLessThanOrEqual(6, count($dataQueries), 'profileUrls should execute a constant small number of data queries.');
    }

    public function test_public_seo_routes_are_stateless_while_trading_keeps_session(): void
    {
        $this->seedItem('stateless-item', 'Stateless Item', 50);

        $seoRoutes = [
            '/',
            '/products/stateless-item',
            '/steal-a-brainrot-trading-calculator',
            '/wiki',
        ];

        foreach ($seoRoutes as $path) {
            $response = $this->get('http://www.sabex.lab'.$path);
            $response->assertOk();
            $this->assertStringContainsString('s-maxage=14400', (string) $response->headers->get('Cache-Control'));
            $this->assertFalse($response->headers->has('Set-Cookie'));
        }

        $routes = Route::getRoutes();
        $seoRoute = $routes->match(request()->create('http://www.sabex.lab/steal-a-brainrot-trading-calculator', 'GET'));
        $seoMiddleware = $seoRoute->gatherMiddleware();
        $this->assertNotContains(StartSession::class, $seoMiddleware);
        $this->assertNotContains(PreventRequestForgery::class, $seoMiddleware);
        $this->assertNotContains(ValidateCsrfToken::class, $seoMiddleware);

        $tradingRoute = $routes->match(request()->create('http://www.sabex.lab/trading', 'GET'));
        $tradingMiddleware = $tradingRoute->gatherMiddleware();
        $this->assertContains('web', $tradingMiddleware);
        $this->assertContains('cache.private', $tradingMiddleware);

        $trading = $this->get('http://www.sabex.lab/trading');
        $trading->assertOk();
        $this->assertStringContainsString('no-store', strtolower((string) $trading->headers->get('Cache-Control')));
    }

    public function test_calculator_catalog_publish_prunes_old_releases(): void
    {
        $item = $this->seedItem('prune-item', 'Prune Item', 120);
        $base = SeoItemVariant::query()->create([
            'seo_item_id' => $item->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);
        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $base->id,
            'seo_value_source_id' => $this->source->id,
            'value_raw' => '120',
            'value_normalized' => 120,
            'currency' => 'ROBUX',
        ]);

        $releasesRoot = SabCalculatorCatalogService::catalogRootPath().'/releases';
        File::ensureDirectoryExists($releasesRoot);
        for ($i = 1; $i <= 7; $i++) {
            File::ensureDirectoryExists($releasesRoot.'/2026010'.$i.'000000-aaaaaaaaaaa'.$i);
        }

        $result = app(SabCalculatorCatalogService::class)->publish($this->site, $this->game);
        $remaining = array_map('basename', File::directories($releasesRoot));
        sort($remaining);

        $this->assertCount(5, $remaining);
        $this->assertContains($result['version'], $remaining);
        $this->assertNotContains('20260101000000-aaaaaaaaaaa1', $remaining);
        $this->assertNotContains('20260102000000-aaaaaaaaaaa2', $remaining);
        $this->assertNotContains('20260103000000-aaaaaaaaaaa3', $remaining);
    }

    private function seedItem(string $slug, string $name, int $income): SeoItem
    {
        return SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
            'slug' => $slug,
            'name' => $name,
            'rarity' => 'secret',
            'description' => '',
            'summary' => '',
            'is_listed' => true,
            'is_publish_html' => true,
            'image_url' => '',
            'local_image_url' => '',
            'avg_coins_raw' => (string) $income,
            'attributes_json' => [
                'rot_rocks' => [
                    'base_income' => $income,
                    'robux_value' => $income,
                ],
            ],
            'sort_order' => 0,
        ]);
    }

    private function insertObservation(int $variantId, Carbon $observedAt, float $value): void
    {
        $maxId = (int) (SeoItemObservation::query()->max('id') ?? 0);
        $observation = new SeoItemObservation([
            'seo_item_variant_id' => $variantId,
            'seo_value_source_id' => $this->source->id,
            'observed_at' => $observedAt,
            'exist_count_raw' => '',
            'value_raw' => (string) $value,
            'value_normalized' => $value,
            'currency' => 'ROBUX',
            'demand' => 'Medium',
            'confidence' => 90,
            'source_payload_hash' => sha1($variantId.'|'.$observedAt->toIso8601String().'|'.$value),
        ]);
        $observation->id = $maxId + 1;
        $observation->save();
    }

    private function seedListing(int $ownerId, ?int $counterpartyId, string $status): TradeListing
    {
        return TradeListing::query()->create([
            'public_id' => (string) Str::ulid(),
            'owner_user_id' => $ownerId,
            'counterparty_user_id' => $counterpartyId,
            'status' => $status,
            'offering_value_snapshot' => 100,
            'looking_value_snapshot' => 100,
            'value_difference_snapshot' => 0,
        ]);
    }

    /**
     * @param  list<array{date: string, value: float|int}>  $points
     */
    private function writeHistory(string $slug, int $variantId, array $points): void
    {
        $path = storage_path('app/seo/sab-price-history/'.$slug.'.json');
        $this->historyFilesToClean[] = $path;
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode([
            'slug' => $slug,
            'variants' => [
                (string) $variantId => $points,
            ],
        ], JSON_UNESCAPED_SLASHES));
    }
}

<?php

namespace Tests\Unit;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemObservation;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Models\SeoValueSource;
use App\Services\Seo\SabBloxUltraSyncService;
use App\Services\Seo\SabMarketValuationService;
use App\Services\Seo\SabPriceHistoryWriter;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabShopSignalParserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\TestCase;

class SabMarketValuationServiceTest extends TestCase
{
    use CreatesSabWikiTables;
    use RefreshDatabase;

    private string $historyDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSeoTables();

        $this->historyDir = storage_path('framework/testing/sab-price-history-market-test');
        File::deleteDirectory($this->historyDir);
        File::ensureDirectoryExists($this->historyDir);

        $dir = $this->historyDir;
        $this->app->instance(SabPriceHistoryWriter::class, new class($dir) extends SabPriceHistoryWriter
        {
            public function __construct(private readonly string $customDir) {}

            public function directory(): string
            {
                return $this->customDir;
            }
        });

        SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
        ]);
        SeoGame::query()->create([
            'seo_site_id' => 1,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->historyDir);
        parent::tearDown();
    }

    public function test_affine_usd_to_robux_conversion_and_tick_rounding(): void
    {
        $service = app(SabMarketValuationService::class);

        $this->assertEqualsWithDelta(199.92, $service->shopUsdToRobux('lolga', 2.29), 0.01);
        $this->assertEqualsWithDelta(23494.52, $service->shopUsdToRobux('lolga', 239.99), 0.05);
        $this->assertEqualsWithDelta(50.0, $service->shopUsdToRobux('bloxboom', 0.99), 0.01);
        $this->assertEqualsWithDelta(32500.0, $service->shopUsdToRobux('p2p', 325.00), 0.01);
        $this->assertEqualsWithDelta(15000.0, $service->shopUsdToRobux('lolga', 1.00, 15000.0), 0.01);

        $this->assertSame(50, SabMarketValuationService::roundTick(18.4));
        $this->assertSame(199, SabMarketValuationService::roundTick(199.2));
        $this->assertSame(200, SabMarketValuationService::roundTick(199.92));
        $this->assertSame(830, SabMarketValuationService::roundTick(831.4));
        $this->assertSame(1675, SabMarketValuationService::roundTick(1671.0));
        $this->assertSame(23750, SabMarketValuationService::roundTick(23748.0));
    }

    public function test_decouples_turnover_demand_from_scarcity_price_pressure_and_locks_deadband(): void
    {
        $rotSource = $this->createRotSource();

        $this->createPricedAnchor('meowl', 'Meowl', 'OG', 23750, 700_000_000, $rotSource, 'AMAZING', 'STABLE');
        $this->createPricedAnchor('skibidi-toilet', 'Skibidi Toilet', 'OG', 19950, 500_000_000, $rotSource, 'HIGH', 'STABLE');
        $this->createPricedAnchor('john-pork', 'John Pork', 'OG', 21999, 550_000_000, $rotSource, 'NORMAL', 'STABLE');
        $this->createPricedAnchor('garama-and-madundung', 'Garama and Madundung', 'Secret', 67, 50_000_000, $rotSource, 'NORMAL', 'STABLE');

        $service = app(SabMarketValuationService::class);
        $result = $service->valuate(['date' => '2026-12-27']);

        $bySlug = collect($result['existing_results'])->keyBy('slug');

        // Meowl: -0.43% gap falls inside +-1.5% deadband -> 0.0% change
        $this->assertSame(23750, $bySlug['meowl']['day1_val']);
        $this->assertSame(0.0, $bySlug['meowl']['delta_pct']);

        // Garama: abundant in-stock sales boost Demand to HIGH without inflating price above 67 R$
        $this->assertSame(67, $bySlug['garama-and-madundung']['day1_val']);
        $this->assertSame(0.0, $bySlug['garama-and-madundung']['delta_pct']);
        $this->assertSame('HIGH', $bySlug['garama-and-madundung']['new_demand']);
        $this->assertSame('STABLE', $bySlug['garama-and-madundung']['new_trend']);

        // Skibidi Toilet: out-of-stock + low-stock scarcity drives mild upward adjustment (+1.50%)
        $this->assertSame(20250, $bySlug['skibidi-toilet']['day1_val']);
        $this->assertGreaterThan(0.0, $bySlug['skibidi-toilet']['delta_pct']);
        $this->assertLessThanOrEqual(5.0, $bySlug['skibidi-toilet']['delta_pct']);

        // John Pork: 5-6 days stale inventory + discount drives mild downward adjustment (-1.81%) & LOWERING trend
        $this->assertSame(21600, $bySlug['john-pork']['day1_val']);
        $this->assertLessThan(0.0, $bySlug['john-pork']['delta_pct']);
        $this->assertGreaterThanOrEqual(-5.0, $bySlug['john-pork']['delta_pct']);
        $this->assertSame('LOWERING', $bySlug['john-pork']['new_trend']);

        // Same-day re-run idempotency: running again on 2026-12-27 does NOT double-step prices
        $rerun = $service->valuate(['date' => '2026-12-27']);
        $rerunBySlug = collect($rerun['existing_results'])->keyBy('slug');
        $this->assertSame(20250, $rerunBySlug['skibidi-toilet']['day1_val']);
        $this->assertSame(21600, $rerunBySlug['john-pork']['day1_val']);
    }

    public function test_day0_lock_and_seven_day_rolling_envelope_clamps(): void
    {
        $rotSource = $this->createRotSource();
        $this->createPricedAnchor('skibidi-toilet', 'Skibidi Toilet', 'OG', 19950, 500_000_000, $rotSource);

        $service = app(SabMarketValuationService::class);
        $locked = $service->valuate(['day0_lock' => true, 'date' => '2026-12-27']);
        $this->assertSame(0, $locked['existing_changed_count']);
        $this->assertSame(19950, $locked['existing_results'][0]['day1_val']);
        $this->assertSame(16, $locked['mutations_backfilled_count']);

        // 7-day continuous sellout + price hike capped at +5%/day and +10%/7d (10,000 -> max 11,000)
        $selloutSignals = [];
        for ($d = 1; $d <= 7; $d++) {
            $selloutSignals[$d] = [
                'shop' => 'lolga',
                'usd' => $d <= 2 ? 112.0 : 125.0,
                'in_stock' => false,
                'out_days' => $d,
                'low_stock' => true,
                'stale_days' => 0,
                'discount_eff' => 0.0,
                'sold_7d' => 12,
                'w1' => 0.65,
                'b_trade' => 0.45,
            ];
        }
        $upTrajectory = $service->simulateTrajectory(10000, $selloutSignals);
        $this->assertCount(7, $upTrajectory);
        foreach ($upTrajectory as $point) {
            $this->assertLessThanOrEqual(5.05, abs($point['day_pct']));
            $this->assertLessThanOrEqual(10.0, $point['cum_pct']);
        }
        $this->assertSame(11000, $upTrajectory[6]['val']);
        $this->assertSame('AMAZING', $upTrajectory[6]['demand']);
        $this->assertSame('RISING', $upTrajectory[6]['trend']);

        // 7-day continuous stale + discount capped at -10%/7d (5,000 -> min 4,500)
        $staleSignals = [];
        for ($d = 1; $d <= 7; $d++) {
            $staleSignals[$d] = [
                'shop' => 'lolga',
                'usd' => $d <= 2 ? 46.0 : 41.0,
                'in_stock' => true,
                'out_days' => 0,
                'low_stock' => false,
                'stale_days' => $d + 2,
                'discount_eff' => $d <= 2 ? 0.08 : 0.18,
                'sold_7d' => 0,
                'w1' => 0.65,
                'b_trade' => -0.35,
            ];
        }
        $downTrajectory = $service->simulateTrajectory(5000, $staleSignals);
        foreach ($downTrajectory as $point) {
            $this->assertGreaterThanOrEqual(-10.0, $point['cum_pct']);
        }
        $this->assertSame(4500, $downTrajectory[6]['val']);
        $this->assertSame('LOWERING', $downTrajectory[6]['trend']);
    }

    public function test_unpriced_items_tier1_tier4_exclusions_and_16_mutation_backfill_preserving_rot_rocks(): void
    {
        $rotSource = $this->createRotSource();

        // Existing item with only 2 rot.rocks mutations (Gold=1234, Rainbow=5555) -> must keep them untouched and add 14 missing
        $oldItem = $this->createPricedAnchor('burguro-and-fryuro', 'Burguro and Fryuro', 'Secret', 200, 15_000_000, $rotSource);
        $oldItem->description = 'Burguro and Fryuro is a Secret Brainrot. Community ROBUX trade valuation is currently pending market observation.';
        $oldItem->attributes_json = array_merge((array) $oldItem->attributes_json, [
            'fandom' => [
                'note' => 'Pending market observation.',
            ],
        ]);
        $oldItem->save();
        $goldVar = SeoItemVariant::query()->create([
            'seo_item_id' => $oldItem->id,
            'variant_key' => 'mutation-gold',
            'variant_name' => 'Gold',
            'variant_type' => 'mutation',
            'mutation' => 'Gold',
            'mutation_name' => 'Gold',
            'multiplier' => 1.25,
            'attributes_json' => ['rot_id' => 'rot-gold-1'],
        ]);
        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $goldVar->id,
            'seo_value_source_id' => $rotSource->id,
            'value_normalized' => 1234,
            'currency' => 'ROBUX',
        ]);
        $rainbowVar = SeoItemVariant::query()->create([
            'seo_item_id' => $oldItem->id,
            'variant_key' => 'mutation-rainbow',
            'variant_name' => 'Rainbow',
            'variant_type' => 'mutation',
            'mutation' => 'Rainbow',
            'mutation_name' => 'Rainbow',
            'multiplier' => 10.0,
            'attributes_json' => ['rot_id' => 'rot-rb-1'],
        ]);
        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $rainbowVar->id,
            'seo_value_source_id' => $rotSource->id,
            'value_normalized' => 5555,
            'currency' => 'ROBUX',
        ]);

        // Unpriced Tier-1 DLC item: Kitsune (with legacy pending market observation copy that should be cleared on pricing)
        $kitsune = $this->makeUnpricedItem('kitsune', 'Kitsune', 'Secret', 240_000_000, null, [
            'fandom' => [
                'obtain_raw' => 'Limited DLC Merch Code',
                'status_raw' => 'Unobtainable',
                'note' => 'Income and cost verified from Fandom infobox. Community trade value is pending market observation.',
            ],
        ]);
        $kitsune->description = 'Kitsune is a Secret Brainrot earning $240M/s. Community trade value is pending market observation.';
        $kitsune->save();

        // Unpriced Tier-1 high-turnover lowering item: Krampus
        $krampus = $this->makeUnpricedItem('krampus', 'Krampus', 'Secret', 450_000_000, null, [
            'fandom' => ['obtain_raw' => 'Christmas Fuse'],
        ]);
        $krampus->description = 'Krampus generates $450M/s. Community ROBUX trade valuation is currently pending market observation.';
        $krampus->save();

        // Unpriced Tier-4 official Robux item (no shop signal override when we pass custom subset or test Tier-4 item)
        $robuxPet = $this->makeUnpricedItem('ginger-reindeer-test', 'Ginger Reindeer Test', 'Secret', 120_000_000, 3000, [
            'fandom' => ['obtain_raw' => 'Shop 4,999 Robux (Limited 3,000 Stock)', 'status_raw' => 'Unobtainable'],
        ]);

        // Unpriced Brainrot God with official Robux absent -> scaled 0.06x and capped <= 350 R$
        $godItem = $this->makeUnpricedItem('god-cap-test', 'God Cap Test', 'Brainrot God', 80_000_000, 500, [
            'fandom' => ['obtain_raw' => 'Shop 499 Robux'],
        ]);
        // Pure Brainrot God without official Robux (Wait: let's test pure Brainrot God via DLC/tradeable or tier4Fundamental directly)
        [$godFundVal] = app(SabMarketValuationService::class)->tier4Fundamental(
            300_000_000,
            200,
            null,
            null,
            'Brainrot God',
            'Conveyor',
            'Obtainable',
            'brainrot-god-test'
        );
        $this->assertLessThanOrEqual(350.0, $godFundVal);

        // Lucky block container item
        $starLb = $this->makeUnpricedItem('star-lucky-block', 'Star Lucky Block', 'Festive', 0, null, [
            'fandom' => ['obtain_raw' => 'Christmas Event'],
        ]);

        // Scrapped item & P0 excluded duplicate item -> must be excluded
        $scrapped = $this->makeUnpricedItem('scrapped-ghost', 'Scrapped Ghost', 'Secret', 100_000_000, null, [
            'fandom' => ['status_raw' => 'Scrapped'],
        ]);
        $p0Excluded = $this->makeUnpricedItem('flying-bee', 'Flying Bee', 'Gear', 0, null, []);

        $result = app(SabMarketValuationService::class)->valuate(['date' => '2026-12-27']);
        $marketSource = SeoValueSource::query()->where('slug', SabMarketValuationService::SOURCE_MARKET_MODEL)->firstOrFail();
        $manualSource = SeoValueSource::query()->where('slug', SabMarketValuationService::SOURCE_MANUAL_OVERRIDE)->firstOrFail();

        $this->assertSame(90, $marketSource->priority);
        $this->assertSame(100, $manualSource->priority);

        // Verify Burguro preserved its 2 rot.rocks mutations untouched and backfilled 14 missing mutations
        $oldItem->refresh()->load('variants.currentValues.source');
        $this->assertCount(17, $oldItem->variants);
        $goldCvs = $oldItem->variants->firstWhere('variant_key', 'mutation-gold')->currentValues;
        $this->assertCount(1, $goldCvs);
        $this->assertSame(SabMarketValuationService::SOURCE_ROT_ROCKS, $goldCvs->first()->source->slug);
        $this->assertEqualsWithDelta(1234.0, (float) $goldCvs->first()->value_normalized, 0.01);

        $hackerVar = $oldItem->variants->firstWhere('variant_key', 'mutation-hacker');
        $this->assertNotNull($hackerVar);
        $this->assertSame('sabex-market-model', data_get($hackerVar->attributes_json, 'catalog_source'));
        $this->assertEqualsWithDelta(1400.0, (float) $hackerVar->currentValues->first()->value_normalized, 0.01);
        $this->assertStringNotContainsString('pending market observation', (string) $oldItem->description);
        $this->assertStringNotContainsString('pending market observation', strtolower((string) data_get($oldItem->attributes_json, 'fandom.note')));

        // Verify Kitsune got base + 16 standard mutations = 17 variants, high DLC valuation, price history JSON, and observations
        $kitsune->refresh()->load('variants.currentValues.source');
        $this->assertCount(17, $kitsune->variants);
        $kitsuneBaseVal = (float) data_get($kitsune->attributes_json, 'market_model.robux_value');
        $this->assertGreaterThan(25000, $kitsuneBaseVal);
        $this->assertSame('shop_calibrated', data_get($kitsune->attributes_json, 'market_model.mode'));
        $this->assertStringNotContainsString('pending market observation', (string) data_get($kitsune->attributes_json, 'fandom.note'));
        $this->assertStringNotContainsString('pending market observation', (string) $kitsune->description);

        $kitsuneHistory = app(SabPriceHistoryWriter::class)->read('kitsune');
        $this->assertCount(17, $kitsuneHistory['variants']);

        // Verify Krampus decoupled HIGH demand + LOWERING trend and cleared pending copy
        $krampus->refresh();
        $this->assertSame('HIGH', data_get($krampus->attributes_json, 'market_model.demand'));
        $this->assertSame('LOWERING', data_get($krampus->attributes_json, 'market_model.trend'));
        $this->assertStringNotContainsString('pending market observation', (string) $krampus->description);

        // Verify Star Lucky Block = 150 R$ & Official Robux discounted item priced
        $starLb->refresh();
        $this->assertSame(150, data_get($starLb->attributes_json, 'market_model.robux_value'));
        $robuxPet->refresh();
        $this->assertGreaterThan(500, (int) data_get($robuxPet->attributes_json, 'market_model.robux_value'));
        $this->assertLessThan(4999, (int) data_get($robuxPet->attributes_json, 'market_model.robux_value'));
        $this->assertGreaterThan(0, (int) data_get($godItem->fresh()->attributes_json, 'market_model.robux_value'));

        // Verify Scrapped and P0 excluded items were NOT priced
        $this->assertNull(data_get($scrapped->fresh()->attributes_json, 'market_model'));
        $this->assertNull(data_get($p0Excluded->fresh()->attributes_json, 'market_model'));
        $this->assertGreaterThan(20, SeoItemObservation::query()->count());
    }

    public function test_shop_signal_parser_handles_csv_bloxboom_html_lolga_jsonld_aliases_and_pollution_filters(): void
    {
        $this->makeUnpricedItem('kitsune', 'Kitsune', 'Secret', 240_000_000, null, [
            'fandom' => ['obtain_raw' => 'Limited DLC Code'],
        ]);
        $this->makeUnpricedItem('jolly-narwhal', 'Jolly Narwhal', 'Secret', 230_000_000, null, [
            'fandom' => ['obtain_raw' => 'Ice Fishing'],
        ]);
        $this->makeUnpricedItem('bravestone-and-mouse', 'Bravestone and Mouse', 'Secret', 3_600_000, null);
        $this->makeUnpricedItem('los-67', 'Los 67', 'Secret', 22_500_000, null);
        $this->makeUnpricedItem('esok-sekolah', 'Esok Sekolah', 'Secret', 30_000_000, null);

        $parser = app(SabShopSignalParserService::class);

        // 1. CSV with historical alias (Rock and Kevin) + cross-game GAG Kitsune ($3.99) + PS99 Huge Jolly Narwhal ($1.50) + income mismatch
        $csv = implode("\n", [
            'alias_name,shop,price_usd,in_stock,sold_7d,income,game',
            'Rock and Kevin,p2p,2.75,true,5,3.6M/s,steal-a-brainrot',
            'Kitsune,lolga,3.99,true,10,,grow-a-garden',
            'Kitsune,p2p,4.50,true,2,,steal-a-brainrot',
            'Huge Jolly Narwhal,p2p,1.50,true,8,,pet-simulator-99',
            'Jolly Narwhal,p2p,75.00,true,4,10M/s,steal-a-brainrot',
            'Jolly Narwhal,lolga,99.99,false,6,230M/s,steal-a-brainrot',
        ]);

        $csvParsed = $parser->parsePayload($csv, 'csv');
        $this->assertCount(2, $csvParsed['accepted']);
        $this->assertCount(4, $csvParsed['rejected']);
        $this->assertArrayHasKey('bravestone-and-mouse', $csvParsed['grouped']);
        $this->assertArrayHasKey('jolly-narwhal', $csvParsed['grouped']);
        $this->assertArrayNotHasKey('kitsune', $csvParsed['grouped']);

        // 2. BloxBoom Next.js RSC stream containing MM2 (must ignore) and SAB (base + Gold mutation with 1.25x income 37.5M/s)
        $rscInner = json_encode([
            'murder-mystery-2' => [
                [
                    'id' => 'gid://shopify/Product/1',
                    'title' => 'Icebreaker Knife',
                    'availableForSale' => true,
                    'collections' => ['edges' => [['node' => ['title' => 'Murder Mystery 2']]]],
                    'priceRange' => ['minVariantPrice' => ['amount' => '5.19']],
                ],
            ],
            'steal-a-brainrot' => [
                [
                    'id' => 'gid://shopify/Product/2',
                    'title' => 'Los 67 ($22.5M/s)',
                    'availableForSale' => true,
                    'collections' => ['edges' => [['node' => ['title' => 'Steal A Brainrot']], ['node' => ['title' => 'Original']]]],
                    'priceRange' => ['minVariantPrice' => ['amount' => '2.49']],
                    'compareAtPriceRange' => ['minVariantPrice' => ['amount' => '4.51']],
                ],
                [
                    'id' => 'gid://shopify/Product/3',
                    'title' => 'Esok Sekolah (Gold) ($37.5M/s)',
                    'availableForSale' => false,
                    'collections' => ['edges' => [['node' => ['title' => 'Steal A Brainrot']], ['node' => ['title' => 'Gold']]]],
                    'priceRange' => ['minVariantPrice' => ['amount' => '1.19']],
                ],
            ],
        ], JSON_UNESCAPED_SLASHES);
        $bloxBoomHtml = '<!DOCTYPE html><html><body><script>self.__next_f.push([1,'.json_encode('29:'.$rscInner).'])</script></body></html>';

        $bbParsed = $parser->parsePayload($bloxBoomHtml, 'bloxboom_html');
        $this->assertCount(2, $bbParsed['accepted']);
        $this->assertSame(2.49, $bbParsed['grouped']['los-67']['shops'][0]['usd']);
        $this->assertSame(1.19, $bbParsed['grouped']['esok-sekolah']['mutations']['Gold'][0]['usd']);
        $this->assertFalse($bbParsed['grouped']['esok-sekolah']['mutations']['Gold'][0]['in_stock']);

        // 3. LOLGA Schema.org JSON-LD HTML
        $lolgaHtml = '<html><head><script type="application/ld+json">'.json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => 'Jolly Narwhal - Steal a Brainrot',
            'url' => 'https://www.lolga.com/steal-a-brainrot/jolly-narwhal',
            'offers' => [
                '@type' => 'AggregateOffer',
                'offers' => [
                    ['@type' => 'Offer', 'name' => 'Jolly Narwhal (230M/S)', 'price' => '99.99', 'availability' => 'https://schema.org/OutOfStock'],
                ],
            ],
        ], JSON_UNESCAPED_SLASHES).'</script></head></html>';

        $lolgaParsed = $parser->parsePayload($lolgaHtml, 'lolga_html');
        $this->assertCount(1, $lolgaParsed['accepted']);
        $this->assertFalse($lolgaParsed['grouped']['jolly-narwhal']['shops'][0]['in_stock']);
        $this->assertSame(1, $lolgaParsed['grouped']['jolly-narwhal']['shops'][0]['out_days']);
    }

    public function test_bloxultra_hampel_calibration_and_offline_graceful_degradation(): void
    {
        $rotSource = $this->createRotSource();
        $this->createPricedAnchor('meowl', 'Meowl', 'OG', 23750, 700_000_000, $rotSource);
        $this->createPricedAnchor('john-pork', 'John Pork', 'OG', 21999, 550_000_000, $rotSource);
        $this->createPricedAnchor('skibidi-toilet', 'Skibidi Toilet', 'OG', 19950, 500_000_000, $rotSource);
        $this->createPricedAnchor('los-dragons', 'Los Dragons', 'Secret', 12450, 425_000_000, $rotSource);
        $unpriced = $this->makeUnpricedItem('frost-chimera-new', 'Frost Chimera New', 'Secret', 180_000_000, null, [
            'fandom' => ['obtain_raw' => 'Santa Event'],
        ]);

        $bloxService = app(SabBloxUltraSyncService::class);
        $this->assertSame(1000.0, $bloxService->rejectImpulseJump(8000.0, 1000.0, false));
        $this->assertSame(8000.0, $bloxService->rejectImpulseJump(8000.0, 1000.0, true));

        $hampel = $bloxService->hampelFilterSeries([100.0, 102.0, 99.0, 101.0, 9500.0]);
        $this->assertSame(101.0, $hampel[4]);

        Http::fake([
            'bloxultra.com/*' => Http::sequence()
                ->push([
                    'updatedAt' => '2026-12-27T00:00:00Z',
                    'items' => [
                        ['slug' => 'meowl', 'name' => 'Meowl', 'value' => 115.57],
                        ['slug' => 'john-pork', 'name' => 'John Pork', 'value' => 100.00],
                        ['slug' => 'skibidi-toilet', 'name' => 'Skibidi Toilet', 'value' => 94.44],
                        ['slug' => 'los-dragons', 'name' => 'Los Dragons', 'value' => 25.70],
                        ['slug' => 'frost-chimera-new', 'name' => 'Frost Chimera New', 'value' => 16.0],
                    ],
                ], 200)
                ->push('Gateway Timeout', 504),
        ]);

        $res = app(SabMarketValuationService::class)->valuate([
            'fetch_bloxultra' => true,
            'date' => '2026-12-27',
        ]);
        $this->assertSame(1, $res['bloxultra_matched']);
        $this->assertStringContainsString('BloxUltra', (string) data_get($unpriced->fresh()->attributes_json, 'market_model.basis'));

        // Network failure degrades gracefully without throwing
        $degraded = app(SabMarketValuationService::class)->valuate([
            'dry_run' => true,
            'fetch_bloxultra' => true,
            'date' => '2026-12-27',
        ]);
        $this->assertSame(0, $degraded['bloxultra_matched']);
    }

    private function createRotSource(): SeoValueSource
    {
        return SeoValueSource::query()->create([
            'slug' => SabMarketValuationService::SOURCE_ROT_ROCKS,
            'name' => 'Rot Rocks Calculator',
            'url' => 'https://rot.rocks/trading/calculator',
            'parser_type' => 'json_api',
            'priority' => SabMarketValuationService::PRIORITY_ROT_ROCKS,
            'enabled' => true,
        ]);
    }

    private function createPricedAnchor(
        string $slug,
        string $name,
        string $rarity,
        float $robuxValue,
        float $baseIncome,
        SeoValueSource $rotSource,
        string $demand = 'NORMAL',
        string $trend = 'STABLE',
    ): SeoItem {
        $item = SeoItem::query()->create([
            'seo_game_id' => 1,
            'slug' => $slug,
            'name' => $name,
            'rarity' => $rarity,
            'is_listed' => true,
            'is_publish_html' => true,
            'avg_coins_raw' => (string) $baseIncome,
            'attributes_json' => [
                'rot_rocks' => [
                    'rot_id' => 'rot-'.$slug,
                    'base_income' => $baseIncome,
                    'robux_value' => $robuxValue,
                    'demand' => $demand,
                    'trend' => $trend,
                ],
            ],
        ]);
        $base = SeoItemVariant::query()->create([
            'seo_item_id' => $item->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);
        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $base->id,
            'seo_value_source_id' => $rotSource->id,
            'value_raw' => (string) $robuxValue,
            'value_normalized' => $robuxValue,
            'currency' => 'ROBUX',
            'demand' => $demand,
        ]);

        return $item;
    }

    /**
     * @param  array<string, mixed>  $attributesJson
     */
    private function makeUnpricedItem(
        string $slug,
        string $name,
        string $rarity,
        float $baseIncome,
        ?int $totalExists = null,
        array $attributesJson = [],
    ): SeoItem {
        if ($baseIncome > 0 && ! isset($attributesJson['rot_rocks']['base_income'])) {
            $attributesJson['rot_rocks']['base_income'] = $baseIncome;
        }

        return SeoItem::query()->create([
            'seo_game_id' => 1,
            'slug' => $slug,
            'name' => $name,
            'rarity' => $rarity,
            'total_exists' => $totalExists,
            'is_listed' => true,
            'is_publish_html' => true,
            'avg_coins_raw' => $baseIncome > 0 ? (string) $baseIncome : '',
            'attributes_json' => $attributesJson,
        ]);
    }
}

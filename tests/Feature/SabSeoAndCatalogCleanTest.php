<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemVariant;
use App\Models\SeoNewsArticle;
use App\Models\SeoSite;
use App\Models\SeoValueSource;
use App\Models\TradeListing;
use App\Models\TradeUser;
use App\Services\Seo\SabCalculatorCatalogService;
use App\Services\Seo\SabExistCountCatalogService;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabRotCalculatorSyncService;
use App\Services\Seo\SabSitemapBuilder;
use App\Services\Seo\SabWikiCatalogService;
use App\Services\Seo\SabWikiMissingItemsService;
use App\Services\Seo\SabWikiPageDefinitions;
use App\Support\SabCanonicalSlugs;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\Concerns\CreatesTradeTables;
use Tests\TestCase;

class SabSeoAndCatalogCleanTest extends TestCase
{
    use CreatesSabWikiTables;
    use CreatesTradeTables;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sab.hosts.www' => 'www.sabex.lab',
            'sab.sitemap_cache_ttl' => 0,
        ]);
        $this->createSeoTables();
        $this->createTradeTables();
        SabSitemapBuilder::forgetCache();
        File::delete(SabWikiCatalogService::path());
        File::delete(SabExistCountCatalogService::path());
        File::deleteDirectory(SabCalculatorCatalogService::rootPath());
    }

    protected function tearDown(): void
    {
        SabSitemapBuilder::forgetCache();
        File::delete(SabWikiCatalogService::path());
        File::delete(SabExistCountCatalogService::path());
        File::deleteDirectory(SabCalculatorCatalogService::rootPath());
        foreach ([
            'vampira-cappucina',
            'trenotubo-axolotrico-9000',
            'noo-my-examen',
            'og-test-brainrot',
            'flying-bee',
            'conetto-morsetto',
        ] as $slug) {
            File::delete(storage_path('app/seo/sab-price-history/'.$slug.'.json'));
        }
        parent::tearDown();
    }

    public function test_clean_items_command_supports_dry_run_merges_16_pairs_unlists_12_misc_and_is_idempotent(): void
    {
        $game = $this->seedSabSiteAndGame();

        // Seed all 16 duplicate pairs with representative real-world attributes
        foreach (SabCanonicalSlugs::DUPLICATE_SLUG_MAP as $legacySlug => $canonicalSlug) {
            $legacyOverrides = match ($legacySlug) {
                'liril-laril' => [
                    'wiki_page_id' => 169,
                    'is_listed' => false,
                    'is_publish_html' => false,
                ],
                'cornetto-morsetto' => [
                    'wiki_page_id' => 26686,
                    'summary' => 'Cornetto summary migrated to Conetto.',
                    'description' => 'Cornetto description migrated to Conetto.',
                ],
                'noo-my-examine' => [
                    'wiki_page_id' => 3442,
                    'total_exists' => 99999,
                    'attributes_json' => ['rot_rocks' => ['rot_id' => 'legacy-frozen-rot', 'robux_value' => 999]],
                ],
                'trenoturbo-axolotrico-9000' => [
                    'attributes_json' => ['rot_rocks' => ['rot_id' => 'rot-trenoturbo-9000']],
                ],
                'beluga-beluga' => [
                    'rarity' => '',
                    'total_exists' => 9_500_000,
                ],
                'ganganzelli-turlala' => [
                    'name' => 'Ganganzelli Turlala',
                    'total_exists' => 271_300,
                ],
                'burguro-and-fryuro-outdated' => [
                    'name' => 'Burguro And Fryuro (Outdated',
                ],
                default => [
                    'wiki_page_id' => null,
                ],
            };

            $canonicalOverrides = match ($canonicalSlug) {
                'lirili-larila' => [
                    'wiki_page_id' => null,
                    'rarity' => 'common',
                    'is_listed' => false,
                    'is_publish_html' => false,
                ],
                'conetto-morsetto' => [
                    'wiki_page_id' => null,
                    'summary' => '',
                    'description' => '',
                ],
                'noo-my-examen' => [
                    'wiki_page_id' => null,
                    'total_exists' => 8_970,
                    'attributes_json' => ['rot_rocks' => ['rot_id' => 'active-examen-rot', 'robux_value' => 129]],
                ],
                'trenotubo-axolotrico-9000' => [
                    'wiki_page_id' => 18635,
                    'attributes_json' => ['rot_rocks' => ['base_income' => 255000]],
                ],
                'belula-beluga' => [
                    'wiki_page_id' => 2173,
                    'rarity' => 'brainrot god',
                    'total_exists' => 14_000_089,
                ],
                'ganganzelli-trulala' => [
                    'name' => 'Ganganzelli Trulala',
                    'wiki_page_id' => 511,
                    'total_exists' => 271_280,
                ],
                default => [
                    'rarity' => 'secret',
                ],
            };

            $this->seedItem($game, array_merge([
                'slug' => $legacySlug,
                'name' => ucwords(str_replace('-', ' ', $legacySlug)),
                'is_listed' => true,
                'is_publish_html' => true,
            ], $legacyOverrides));

            $this->seedItem($game, array_merge([
                'slug' => $canonicalSlug,
                'name' => ucwords(str_replace('-', ' ', $canonicalSlug)),
                'is_listed' => true,
                'is_publish_html' => true,
            ], $canonicalOverrides));
        }

        // Seed distinct characters that MUST NOT be touched
        $distinctProtected = [
            'jelly-moby' => 7001,
            'jolly-moby' => 7002,
            'piccione-macchina' => 7003,
            'chillin-chili' => 7004,
            'chill-chili' => 7005,
            'agarrini-la-palini' => 7006,
            'agarrini-la-coalini' => 7007,
        ];
        foreach ($distinctProtected as $slug => $wikiId) {
            $this->seedItem($game, [
                'slug' => $slug,
                'name' => ucwords(str_replace('-', ' ', $slug)),
                'rarity' => 'Secret',
                'wiki_page_id' => $wikiId,
                'is_listed' => true,
                'is_publish_html' => true,
            ]);
        }

        // Seed all 12 misc & empty-shell items
        foreach (SabCanonicalSlugs::UNLISTED_MISC_AND_SHELL_SLUGS as $miscSlug) {
            $this->seedItem($game, [
                'slug' => $miscSlug,
                'name' => ucwords(str_replace('-', ' ', $miscSlug)),
                'rarity' => $miscSlug === 'flying-bee' ? 'Gear' : ($miscSlug === 'bee-emperor-base' ? 'Base Skin' : ''),
                'is_listed' => true,
                'is_publish_html' => true,
            ]);
        }

        // Seed #471 frogo-clovero (retained item with missing rarity)
        $this->seedItem($game, [
            'slug' => 'frogo-clovero',
            'name' => 'Frogo Clovero',
            'rarity' => '',
            'total_exists' => 450,
            'is_listed' => true,
            'is_publish_html' => true,
            'attributes_json' => ['rot_rocks' => ['rarity' => '']],
        ]);

        // Seed lowercase dirty rarities + event Lucky Block rarity that must stay untouched
        $dirtyRarities = [
            'dirty-secret' => ['secret', 'Secret'],
            'dirty-god' => ['brainrot god', 'Brainrot God'],
            'dirty-og' => ['og', 'OG'],
            'dirty-mythic' => ['mythic', 'Mythic'],
            'dirty-epic' => ['epic', 'Epic'],
            'dirty-common' => ['common', 'Common'],
        ];
        foreach ($dirtyRarities as $slug => [$raw, $expected]) {
            $this->seedItem($game, [
                'slug' => $slug,
                'name' => $slug,
                'rarity' => $raw,
                'attributes_json' => ['rot_rocks' => ['rarity' => $raw]],
            ]);
        }
        $this->seedItem($game, [
            'slug' => 'festive-lucky-block',
            'name' => 'Festive Lucky Block',
            'rarity' => 'Festive',
            'is_listed' => true,
            'is_publish_html' => true,
        ]);

        $totalRowsBefore = SeoItem::query()->count();

        // 1. Dry-run must not write any changes
        $this->artisan('seo:sab-clean-items --dry-run')
            ->expectsOutput('SAB catalog cleanup dry-run completed.')
            ->expectsOutput('Duplicates merged: 16')
            ->expectsOutput('Misc/shell items unlisted: 12')
            ->expectsOutput('Curated rarity backfilled: 1')
            ->assertSuccessful();

        $this->assertTrue((bool) SeoItem::query()->where('slug', 'flying-bee')->value('is_listed'));
        $this->assertTrue((bool) SeoItem::query()->where('slug', 'noo-my-examine')->value('is_listed'));
        $this->assertSame('', (string) SeoItem::query()->where('slug', 'frogo-clovero')->value('rarity'));
        $this->assertSame('og', (string) SeoItem::query()->where('slug', 'dirty-og')->value('rarity'));

        // 2. Live execution applies all merges, unlistings, backfills, and casing normalizations without deleting rows
        $this->artisan('seo:sab-clean-items')
            ->expectsOutput('SAB catalog cleanup completed.')
            ->expectsOutput('Duplicates merged: 16')
            ->expectsOutput('Misc/shell items unlisted: 12')
            ->expectsOutput('Curated rarity backfilled: 1')
            ->assertSuccessful();

        $this->assertSame($totalRowsBefore, SeoItem::query()->count(), 'No rows may be physically deleted.');

        foreach (SabCanonicalSlugs::DUPLICATE_SLUG_MAP as $legacySlug => $canonicalSlug) {
            $legacy = SeoItem::query()->where('slug', $legacySlug)->firstOrFail();
            $this->assertFalse((bool) $legacy->is_listed, "{$legacySlug} should be unlisted");
            $this->assertFalse((bool) $legacy->is_publish_html, "{$legacySlug} should be unpublished");
            $this->assertNull($legacy->wiki_page_id, "{$legacySlug} wiki_page_id should be cleared");
        }

        $lirili = SeoItem::query()->where('slug', 'lirili-larila')->firstOrFail();
        $this->assertSame(169, $lirili->wiki_page_id);
        $this->assertSame('Common', $lirili->rarity);

        $conetto = SeoItem::query()->where('slug', 'conetto-morsetto')->firstOrFail();
        $this->assertSame(26686, $conetto->wiki_page_id);
        $this->assertSame('Cornetto summary migrated to Conetto.', $conetto->summary);
        $this->assertSame('Cornetto description migrated to Conetto.', $conetto->description);

        $examen = SeoItem::query()->where('slug', 'noo-my-examen')->firstOrFail();
        $this->assertSame(3442, $examen->wiki_page_id);
        $this->assertSame(8_970, $examen->total_exists, 'Frozen legacy total_exists must not overwrite active canonical item.');
        $this->assertSame('active-examen-rot', data_get($examen->attributes_json, 'rot_rocks.rot_id'));

        $trenotubo = SeoItem::query()->where('slug', 'trenotubo-axolotrico-9000')->firstOrFail();
        $this->assertSame('rot-trenoturbo-9000', data_get($trenotubo->attributes_json, 'rot_rocks.rot_id'));

        $belula = SeoItem::query()->where('slug', 'belula-beluga')->firstOrFail();
        $this->assertSame(14_000_089, $belula->total_exists);
        $this->assertSame('Brainrot God', $belula->rarity);

        $ganganzelli = SeoItem::query()->where('slug', 'ganganzelli-trulala')->firstOrFail();
        $this->assertSame(271_300, $ganganzelli->total_exists);
        $this->assertContains('ganganzelli-turlala', data_get($ganganzelli->attributes_json, 'aliases', []));
        $this->assertContains('Ganganzelli Turlala', data_get($ganganzelli->attributes_json, 'aliases', []));

        foreach ($distinctProtected as $slug => $wikiId) {
            $protected = SeoItem::query()->where('slug', $slug)->firstOrFail();
            $this->assertTrue((bool) $protected->is_listed, "Distinct character {$slug} must remain listed");
            $this->assertTrue((bool) $protected->is_publish_html, "Distinct character {$slug} must remain published");
            $this->assertSame($wikiId, $protected->wiki_page_id);
        }

        foreach (SabCanonicalSlugs::UNLISTED_MISC_AND_SHELL_SLUGS as $miscSlug) {
            $misc = SeoItem::query()->where('slug', $miscSlug)->firstOrFail();
            $this->assertFalse((bool) $misc->is_listed, "{$miscSlug} must be unlisted");
            $this->assertFalse((bool) $misc->is_publish_html, "{$miscSlug} must be unpublished");
        }

        $frogo = SeoItem::query()->where('slug', 'frogo-clovero')->firstOrFail();
        $this->assertTrue((bool) $frogo->is_listed);
        $this->assertSame('Secret', $frogo->rarity);
        $this->assertSame('Secret', data_get($frogo->attributes_json, 'rot_rocks.rarity'));

        foreach ($dirtyRarities as $slug => [$raw, $expected]) {
            $item = SeoItem::query()->where('slug', $slug)->firstOrFail();
            $this->assertSame($expected, $item->rarity);
            $this->assertSame($expected, data_get($item->attributes_json, 'rot_rocks.rarity'));
        }

        $festive = SeoItem::query()->where('slug', 'festive-lucky-block')->firstOrFail();
        $this->assertSame('Festive', $festive->rarity);
        $this->assertTrue((bool) $festive->is_listed);

        // 3. Re-running is strictly idempotent with zero mutations
        $this->artisan('seo:sab-clean-items')
            ->expectsOutput('Duplicates merged: 0')
            ->expectsOutput('Misc/shell items unlisted: 0')
            ->expectsOutput('Curated rarity backfilled: 0')
            ->expectsOutput('Rarity casing normalized: 0')
            ->assertSuccessful();
    }

    public function test_sync_services_converge_misspelled_slugs_and_normalize_rarity_casing(): void
    {
        $game = $this->seedSabSiteAndGame();
        SeoValueSource::query()->create([
            'slug' => SabRotCalculatorSyncService::SOURCE_SLUG,
            'name' => 'Rot Rocks Calculator',
            'url' => 'https://rot.rocks/trading/calculator',
            'parser_type' => 'json_api',
            'priority' => 80,
            'is_primary_source' => false,
            'enabled' => true,
        ]);

        $this->seedItem($game, [
            'slug' => 'vampira-cappucina',
            'name' => 'Vampira Cappucina',
            'rarity' => 'epic',
            'is_listed' => true,
            'is_publish_html' => true,
        ]);

        Http::preventStrayRequests();
        Http::fake(function (HttpClientRequest $request) {
            $url = $request->url();
            if (str_starts_with($url, 'https://rot.rocks/api/brainrots')) {
                return Http::response([
                    'brainrots' => [
                        [
                            'id' => 'rot-vampira',
                            'name' => 'Vampira Cappuccina',
                            'rarity' => 'epic',
                            'robuxValue' => 45,
                            'baseIncome' => 125000,
                        ],
                        [
                            'id' => 'rot-trenoturbo',
                            'name' => 'Trenoturbo Axolotrico 9000',
                            'rarity' => 'brainrot god',
                            'robuxValue' => 80,
                            'baseIncome' => 255000,
                        ],
                        [
                            'id' => 'rot-examine-old',
                            'name' => 'Noo My Examine',
                            'rarity' => 'secret',
                            'robuxValue' => 999,
                            'baseIncome' => 1750000,
                        ],
                        [
                            'id' => 'rot-examen-active',
                            'name' => 'Noo My Examen',
                            'rarity' => 'secret',
                            'robuxValue' => 129,
                            'baseIncome' => 32500000,
                        ],
                        [
                            'id' => 'rot-og',
                            'name' => 'OG Test Brainrot',
                            'rarity' => 'og',
                            'robuxValue' => 5000,
                            'baseIncome' => 900000000,
                        ],
                        [
                            'id' => 'rot-gear',
                            'name' => 'Flying Bee',
                            'rarity' => 'Gear',
                            'robuxValue' => 10,
                            'baseIncome' => 0,
                        ],
                    ],
                ]);
            }
            if (str_starts_with($url, 'https://rot.rocks/api/mutations')) {
                return Http::response(['mutations' => []]);
            }
            if (str_starts_with($url, 'https://rot.rocks/api/traits')) {
                return Http::response(['traits' => [], 'streakMultipliers' => ['3' => 2, '6' => 3]]);
            }
            if (str_starts_with($url, SabWikiMissingItemsService::API)) {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                if (($query['list'] ?? '') === 'categorymembers') {
                    return Http::response([
                        'query' => [
                            'categorymembers' => [
                                ['title' => 'Cornetto Morsetto'],
                                ['title' => 'Los Losers'],
                            ],
                        ],
                    ]);
                }
                if (($query['page'] ?? '') === 'Cornetto Morsetto') {
                    return Http::response([
                        'parse' => [
                            'title' => 'Cornetto Morsetto',
                            'pageid' => 26686,
                            'wikitext' => [
                                '*' => "{{Brainrot Infobox|income=10M|cost=5B|rarity=secret}}\n",
                            ],
                        ],
                    ]);
                }
            }

            return Http::response([], 404);
        });

        app(SabRotCalculatorSyncService::class)->refresh();

        $this->assertNull(SeoItem::query()->where('slug', 'vampira-cappuccina')->first());
        $this->assertNull(SeoItem::query()->where('slug', 'trenoturbo-axolotrico-9000')->first());
        $this->assertNull(SeoItem::query()->where('slug', 'noo-my-examine')->first());

        $vampira = SeoItem::query()->where('slug', 'vampira-cappucina')->firstOrFail();
        $this->assertSame('Epic', $vampira->rarity);
        $this->assertSame('Epic', data_get($vampira->attributes_json, 'rot_rocks.rarity'));

        $trenotubo = SeoItem::query()->where('slug', 'trenotubo-axolotrico-9000')->firstOrFail();
        $this->assertSame('Brainrot God', $trenotubo->rarity);
        $this->assertSame('Brainrot God', data_get($trenotubo->attributes_json, 'rot_rocks.rarity'));

        $examen = SeoItem::query()->where('slug', 'noo-my-examen')->firstOrFail();
        $this->assertSame('Secret', $examen->rarity);
        $this->assertSame(129.0, (float) data_get($examen->attributes_json, 'rot_rocks.robux_value'));

        $ogItem = SeoItem::query()->where('slug', 'og-test-brainrot')->firstOrFail();
        $this->assertSame('OG', $ogItem->rarity);
        $this->assertSame('OG', data_get($ogItem->attributes_json, 'rot_rocks.rarity'));

        $flyingBee = SeoItem::query()->where('slug', 'flying-bee')->firstOrFail();
        $this->assertFalse((bool) $flyingBee->is_listed);
        $this->assertFalse((bool) $flyingBee->is_publish_html);

        app(SabWikiMissingItemsService::class)->sync(false, 10, 0, 0);

        $this->assertNull(SeoItem::query()->where('slug', 'cornetto-morsetto')->first());
        $this->assertNull(SeoItem::query()->where('slug', 'los-losers')->first());
        $conetto = SeoItem::query()->where('slug', 'conetto-morsetto')->firstOrFail();
        $this->assertSame('Secret', $conetto->rarity);
        $this->assertSame('Secret', data_get($conetto->attributes_json, 'rot_rocks.rarity'));
    }

    public function test_all_16_duplicate_slugs_and_html_suffix_301_redirect_on_item_and_price_history(): void
    {
        $game = $this->seedSabSiteAndGame();

        foreach (SabCanonicalSlugs::DUPLICATE_SLUG_MAP as $legacySlug => $canonicalSlug) {
            $item = $this->seedItem($game, [
                'slug' => $canonicalSlug,
                'name' => ucwords(str_replace('-', ' ', $canonicalSlug)),
                'rarity' => 'Secret',
                'is_listed' => true,
                'is_publish_html' => true,
            ]);
            SeoItemVariant::query()->create([
                'seo_item_id' => $item->id,
                'variant_key' => 'base',
                'variant_name' => 'Base',
                'variant_type' => 'base',
                'multiplier' => 1,
            ]);

            $this->get('http://www.sabex.lab/products/'.$legacySlug)
                ->assertStatus(301)
                ->assertRedirect('/products/'.$canonicalSlug);

            $this->get('http://www.sabex.lab/products/'.$legacySlug.'.html')
                ->assertStatus(301)
                ->assertRedirect('/products/'.$canonicalSlug);

            $this->get('http://www.sabex.lab/products/'.$canonicalSlug.'.html')
                ->assertStatus(301)
                ->assertRedirect('/products/'.$canonicalSlug);

            $this->get('http://www.sabex.lab/products/'.$legacySlug.'/price-history.json')
                ->assertStatus(301)
                ->assertRedirect('/products/'.$canonicalSlug.'/price-history.json');

            $this->get('http://www.sabex.lab/products/'.$canonicalSlug.'.html/price-history.json')
                ->assertStatus(301)
                ->assertRedirect('/products/'.$canonicalSlug.'/price-history.json');
        }

        $this->get('http://www.sabex.lab/products/noo-my-examen')->assertOk();
        $this->get('http://www.sabex.lab/products/noo-my-examen/price-history.json')
            ->assertOk()
            ->assertJsonPath('slug', 'noo-my-examen');
    }

    public function test_sitemap_lastmod_expired_open_listings_profile_sql_pagination_and_robots_alignment(): void
    {
        $game = $this->seedSabSiteAndGame();
        $this->seedItem($game, [
            'slug' => 'krampus',
            'name' => 'Krampus',
            'rarity' => 'Secret',
            'is_listed' => true,
            'is_publish_html' => true,
        ]);

        // Seed snapshot files with distinct dates to verify exact <lastmod> extraction
        File::ensureDirectoryExists(dirname(SabExistCountCatalogService::path()));
        File::put(SabExistCountCatalogService::path(), json_encode([
            'schema_version' => 1,
            'generated_at' => '2026-12-20T08:00:00+00:00',
            'rows' => [['n' => 'Krampus']],
            'home' => ['stats' => ['total' => 1]],
        ], JSON_UNESCAPED_SLASHES));

        File::ensureDirectoryExists(dirname(SabCalculatorCatalogService::manifestPath()));
        File::put(SabCalculatorCatalogService::manifestPath(), json_encode([
            'schema_version' => 1,
            'version' => '20261222-test',
            'synced_at' => '2026-12-22T10:30:00+00:00',
        ], JSON_UNESCAPED_SLASHES));

        File::ensureDirectoryExists(dirname(SabWikiCatalogService::path()));
        File::put(SabWikiCatalogService::path(), json_encode([
            'schema_version' => 1,
            'generated_at' => '2026-12-24T15:45:00+00:00',
            'rows' => [['slug' => 'krampus', 'name' => 'Krampus', 'rarity' => 'Secret']],
            'summary' => ['total' => 1],
        ], JSON_UNESCAPED_SLASHES));

        $mainEntries = collect(app(SabSitemapBuilder::class)->mainUrls())->keyBy('loc');
        $origin = 'https://sabexistcount.com';

        $this->assertArrayNotHasKey($origin.'/trading/new', $mainEntries->all());
        $this->assertSame('2026-12-24', $mainEntries[$origin]['lastmod'] ?? null);
        $this->assertSame('2026-12-20', $mainEntries[$origin.'/sab-exist-count-list']['lastmod'] ?? null);
        $this->assertSame('2026-12-22', $mainEntries[$origin.'/sab-value-list']['lastmod'] ?? null);
        $this->assertSame('2026-12-22', $mainEntries[$origin.'/steal-a-brainrot-trading-calculator']['lastmod'] ?? null);
        $this->assertSame('2026-12-24', $mainEntries[$origin.'/wiki']['lastmod'] ?? null);
        foreach (SabWikiPageDefinitions::shippingPageSlugs() as $wikiSlug) {
            $this->assertSame('2026-12-24', $mainEntries[$origin.'/'.$wikiSlug]['lastmod'] ?? null, "Missing lastmod for {$wikiSlug}");
        }

        // Verify expired STATUS_OPEN listings are excluded while active open & completed listings remain
        $ineligibleUser = $this->createTradeUser('101', 'ineligible_one');
        $eligibleUser = $this->createTradeUser('102', 'eligible_trader');

        $activeOpen = TradeListing::query()->create([
            'owner_user_id' => $ineligibleUser->id,
            'status' => TradeListing::STATUS_OPEN,
            'expires_at' => now()->addHours(12),
        ]);
        $expiredOpen = TradeListing::query()->create([
            'owner_user_id' => $ineligibleUser->id,
            'status' => TradeListing::STATUS_OPEN,
            'expires_at' => now()->subMinute(),
        ]);
        for ($i = 0; $i < 3; $i++) {
            TradeListing::query()->create([
                'owner_user_id' => $eligibleUser->id,
                'status' => TradeListing::STATUS_COMPLETED,
                'completed_at' => now()->subHour(),
                'expires_at' => now()->subDay(),
            ]);
        }

        $tradingXml = $this->get('http://www.sabex.lab/sitemaps/trading-1.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/trading/'.$activeOpen->public_id, (string) $tradingXml);
        $this->assertStringNotContainsString('/trading/'.$expiredOpen->public_id, (string) $tradingXml);

        $profilesXml = $this->get('http://www.sabex.lab/sitemaps/profiles-1.xml')->assertOk()->getContent();
        $this->assertStringContainsString($eligibleUser->profilePath(), (string) $profilesXml);
        $this->assertStringNotContainsString($ineligibleUser->profilePath(), (string) $profilesXml);

        // Verify robots.txt dynamic output matches static public/robots/www.txt rules
        $robotsResponse = $this->get('http://www.sabex.lab/robots.txt')->assertOk();
        $dynamicRobots = trim((string) $robotsResponse->getContent());
        $staticRobots = trim((string) file_get_contents(public_path('robots/www.txt')));

        $this->assertSame($staticRobots, $dynamicRobots);
        $this->assertStringContainsString('Disallow: /api/', $dynamicRobots);
        foreach (['pt', 'es', 'de', 'ru', 'fr', 'tr', 'pl'] as $locale) {
            $this->assertStringContainsString("Disallow: /{$locale}/products/", $dynamicRobots);
            $this->assertStringContainsString("Disallow: /{$locale}/news/", $dynamicRobots);
        }
        $this->assertStringNotContainsString('Disallow: /post', $dynamicRobots);
        $this->assertStringNotContainsString('Disallow: /auth/', $dynamicRobots);
    }

    public function test_p0_trailing_slash_redirects_json_ld_and_meta_lengths(): void
    {
        $game = $this->seedSabSiteAndGame();
        $site = $game->site;

        $secretItem = $this->seedItem($game, [
            'slug' => 'noobini-pizzanini',
            'name' => 'Noobini Pizzanini',
            'rarity' => 'Secret',
            'total_exists' => 123,
            'image_url' => '/uploads/images/sab/noobini.webp',
            'attributes_json' => [
                'fandom' => [
                    'cost_raw' => '$1,000,000',
                    'income_raw' => '$100,000/s',
                    'obtain_raw' => 'Christmas Fuse Event',
                ],
            ],
        ]);
        $secretItem->variants()->create([
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
        ]);
        $secretItem->variants()->create([
            'variant_key' => 'mutation-gold',
            'variant_name' => 'Gold',
            'variant_type' => 'mutation',
            'mutation' => 'Gold',
        ]);
        $secretItem->variants()->create([
            'variant_key' => 'trait-fire',
            'variant_name' => 'Fire',
            'variant_type' => 'trait',
        ]);

        $customRarityItem = $this->seedItem($game, [
            'slug' => 'holiday-mystery',
            'name' => 'Holiday Mystery',
            'rarity' => 'Festive',
        ]);

        // Trailing slash redirects through the real HTTP kernel (MakesHttpRequests::get strips trailing slashes)
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        $r1 = $kernel->handle(\Illuminate\Http\Request::create('http://sabexistcount.com/products/noobini-pizzanini/', 'GET'));
        $this->assertSame(301, $r1->getStatusCode());
        $this->assertSame('http://sabexistcount.com/products/noobini-pizzanini', $r1->headers->get('Location'));

        $r2 = $kernel->handle(\Illuminate\Http\Request::create('http://sabexistcount.com/wiki/', 'GET'));
        $this->assertSame(301, $r2->getStatusCode());
        $this->assertSame('http://sabexistcount.com/wiki', $r2->headers->get('Location'));

        $r3 = $kernel->handle(\Illuminate\Http\Request::create('http://sabexistcount.com/sab-value-list/?q=1&sort=val', 'GET'));
        $this->assertSame(301, $r3->getStatusCode());
        $this->assertSame('http://sabexistcount.com/sab-value-list?q=1&sort=val', $r3->headers->get('Location'));

        $rRoot = $kernel->handle(\Illuminate\Http\Request::create('http://sabexistcount.com/', 'GET'));
        $this->assertSame(200, $rRoot->getStatusCode());

        $rPost = $kernel->handle(\Illuminate\Http\Request::create('http://sabexistcount.com/api/v1/logout/', 'POST'));
        $this->assertNotSame(301, $rPost->getStatusCode());

        $rWww = $kernel->handle(\Illuminate\Http\Request::create('https://www.sabexistcount.com/wiki/', 'GET'));
        $this->assertSame(301, $rWww->getStatusCode());
        $this->assertSame('https://sabexistcount.com/wiki/', $rWww->headers->get('Location'));

        // Product JSON-LD @graph with 3-level BreadcrumbList (Home -> All Secret Brainrots -> Item)
        $ctx3 = app(SabRenderService::class)->itemViewContext('noobini-pizzanini');
        $this->assertLessThanOrEqual(155, mb_strlen($ctx3['seoDescription']));
        preg_match('/<script[^>]*>(.*)<\/script>/s', $ctx3['jsonLd'], $m3);
        $ld3 = json_decode($m3[1] ?? '', true);
        $graph3 = $ld3['@graph'] ?? [];
        $types3 = array_column($graph3, '@type');
        $this->assertContains('WebPage', $types3);
        $this->assertContains('BreadcrumbList', $types3);
        $bc3 = collect($graph3)->firstWhere('@type', 'BreadcrumbList');
        $this->assertCount(3, $bc3['itemListElement']);
        $this->assertSame('All Secret Brainrots', $bc3['itemListElement'][1]['name']);
        $this->assertStringEndsWith('/wiki/all-secret-brainrots', $bc3['itemListElement'][1]['item']);

        // Product without dedicated rarity wiki page falls back to 2-level BreadcrumbList
        $ctx2 = app(SabRenderService::class)->itemViewContext('holiday-mystery');
        preg_match('/<script[^>]*>(.*)<\/script>/s', $ctx2['jsonLd'], $m2);
        $ld2 = json_decode($m2[1] ?? '', true);
        $bc2 = collect($ld2['@graph'] ?? [])->firstWhere('@type', 'BreadcrumbList');
        $this->assertCount(2, $bc2['itemListElement']);

        // /sab-value-list title length <= 60 (even for longest month)
        $vlCtx = app(SabRenderService::class)->valueListViewContext('en');
        $this->assertLessThanOrEqual(60, mb_strlen($vlCtx['seoTitle']));

        // /news JSON-LD @graph with CollectionPage, BreadcrumbList, and ItemList
        SeoNewsArticle::query()->create([
            'seo_site_id' => $site->id,
            'locale' => 'en',
            'type' => SeoNewsArticle::TYPE_NEWS,
            'slug' => 'update-80-notes',
            'title' => 'Update 80 Notes',
            'excerpt' => 'Latest update summary.',
            'body_html' => '<p>Details.</p>',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $newsCtx = app(SabRenderService::class)->newsListViewContext('en');
        preg_match('/<script[^>]*>(.*)<\/script>/s', $newsCtx['jsonLd'], $mn);
        $ldNews = json_decode($mn[1] ?? '', true);
        $newsTypes = array_column($ldNews['@graph'] ?? [], '@type');
        $this->assertContains('CollectionPage', $newsTypes);
        $this->assertContains('BreadcrumbList', $newsTypes);
        $this->assertContains('ItemList', $newsTypes);
        $itemList = collect($ldNews['@graph'] ?? [])->firstWhere('@type', 'ItemList');
        $this->assertSame(1, $itemList['numberOfItems']);
        $this->assertSame('Update 80 Notes', $itemList['itemListElement'][0]['name']);

        // P2: /sitemaps/main.xml emits valid xhtml:link hreflang alternates on multilingual groups only
        SabSitemapBuilder::forgetCache();
        $mainXml = app(SabSitemapBuilder::class)->shardXml('main');
        $this->assertStringContainsString('xmlns:xhtml="http://www.w3.org/1999/xhtml"', $mainXml);
        $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="pt-BR" href="https://sabexistcount.com/pt" />', $mainXml);
        $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="x-default" href="https://sabexistcount.com" />', $mainXml);
        $this->assertNotFalse(simplexml_load_string($mainXml));
        $xml = simplexml_load_string($mainXml);
        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->registerXPathNamespace('xhtml', 'http://www.w3.org/1999/xhtml');
        $productNodes = $xml->xpath('//sm:url[sm:loc="https://sabexistcount.com/products/noobini-pizzanini"]');
        $this->assertCount(1, $productNodes);
        $this->assertCount(0, $productNodes[0]->xpath('xhtml:link'));
        $homeNodes = $xml->xpath('//sm:url[sm:loc="https://sabexistcount.com"]');
        $this->assertCount(1, $homeNodes);
        $this->assertCount(9, $homeNodes[0]->xpath('xhtml:link'));

        // Multilingual SAB Values links keep locale prefix + og:locale + rob-brainrot desc length
        $enHome = $this->get('http://sabexistcount.com/')->assertOk();
        $enHome->assertSee('<meta property="og:locale" content="en_US" />', false);

        $esHome = $this->get('http://sabexistcount.com/es')->assertOk();
        $esHome->assertSee('<meta property="og:locale" content="es_ES" />', false);
        $esHome->assertSee('href="/es/sab-value-list"', false);
        $esHome->assertDontSee('href="/sab-value-list"', false);

        $ptHome = $this->get('http://sabexistcount.com/pt')->assertOk();
        $ptHome->assertSee('<meta property="og:locale" content="pt_BR" />', false);
        $ptHome->assertSee('href="/pt/sab-value-list"', false);
        $ptHome->assertDontSee('href="/sab-value-list"', false);

        $robDesc = SabRenderService::gamesCatalog()[SabRenderService::PAGE_GAME_ROB]['description'] ?? '';
        $this->assertLessThanOrEqual(155, mb_strlen($robDesc));
    }

    private function seedSabSiteAndGame(): SeoGame
    {
        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB Exist Count',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => SabRenderService::defaultSiteSettings(),
        ]);

        return SeoGame::query()->create([
            'seo_site_id' => $site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function seedItem(SeoGame $game, array $overrides): SeoItem
    {
        return SeoItem::query()->create(array_merge([
            'seo_game_id' => $game->id,
            'slug' => 'brainrot',
            'name' => 'Brainrot',
            'rarity' => 'Common',
            'description' => '',
            'summary' => '',
            'is_publish_html' => true,
            'is_listed' => true,
            'image_url' => '',
            'local_image_url' => '',
            'avg_coins_raw' => '100',
            'attributes_json' => [],
            'sort_order' => 0,
        ], $overrides));
    }

    private function createTradeUser(string $sub, string $username): TradeUser
    {
        return TradeUser::query()->create([
            'roblox_sub' => $sub,
            'roblox_user_id' => $sub,
            'username' => $username,
            'display_name' => ucfirst($username),
            'avatar_url' => '',
            'account_status' => TradeUser::STATUS_ACTIVE,
            'profile_visibility' => TradeUser::VISIBILITY_PUBLIC,
            'moderation_status' => TradeUser::MODERATION_CLEAR,
        ]);
    }

    public function test_gsc_growth_batch_product_income_locale_titles_and_trading_faq(): void
    {
        $game = $this->seedSabSiteAndGame();
        $item = $this->seedItem($game, [
            'slug' => 'dragon-cannelloni',
            'name' => 'Dragon Cannelloni',
            'rarity' => 'Secret',
            'total_exists' => 540,
            'image_url' => '/uploads/images/sab/dragon.webp',
            'attributes_json' => [
                'rot_rocks' => [
                    'base_cost' => 200000000000,
                    'base_income' => 200000000,
                ],
                'fandom' => [
                    'obtain_raw' => 'Red Carpet',
                ],
            ],
        ]);
        $variant = $item->variants()->create([
            'variant_key' => 'base',
            'variant_type' => 'base',
            'variant_name' => 'Base',
        ]);
        $source = \App\Models\SeoValueSource::query()->create([
            'slug' => 'rot_rocks_test',
            'name' => 'Rot Rocks Test',
            'priority' => 10,
        ]);
        \App\Models\SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $variant->id,
            'seo_value_source_id' => $source->id,
            'collected_at' => now(),
            'changed_at' => now(),
            'exist_count_raw' => '540',
            'exist_count_normalized' => 540,
            'value_raw' => '150000',
            'value_normalized' => 150000,
        ]);

        $productHtml = (string) $this->get('http://www.sabex.lab/products/dragon-cannelloni')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<nav[^>]*aria-label="Item value tools"[^>]*>.*?href="[^"]*\/sab-value-list"[^>]*>SAB Values<\/a>.*?href="[^"]*\/steal-a-brainrot-trading-calculator"[^>]*>SAB Trading Calculator<\/a>/s', $productHtml);
        $this->assertMatchesRegularExpression('/href="[^"]*\/sab-value-list"[^>]*>SAB Values<\/a>/', $productHtml);
        $this->assertStringContainsString('Value, Income &amp; Exist Count', $productHtml);
        $this->assertDoesNotMatchRegularExpression('/pending market observation/i', (string) preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', (string) $this->extractMetaDescription($productHtml)));
        $metaDesc = $this->extractMetaDescription($productHtml);
        $this->assertStringContainsString('income $200M/s', $metaDesc);
        $this->assertStringContainsString('cost $200B', $metaDesc);
        $this->assertLessThanOrEqual(155, mb_strlen($metaDesc));
        $this->assertStringContainsString('How much does Dragon Cannelloni make and cost in Steal a Brainrot?', $productHtml);
        $this->assertStringContainsString('column-gap:1.5rem;row-gap:.65rem', $productHtml);
        $this->assertStringContainsString('gap:.45rem;white-space:nowrap', $productHtml);
        $this->assertStringNotContainsString('-mx-2 -my-2', $productHtml);

        $esHome = (string) $this->get('http://www.sabex.lab/es')->assertOk()->getContent();
        $this->assertStringContainsString('<title>Existencias de Brainrots (Roba un Brainrot) | SABExistCount</title>', $esHome);

        $esCalc = (string) $this->get('http://www.sabex.lab/es/steal-a-brainrot-trading-calculator')->assertOk()->getContent();
        $this->assertStringContainsString('Roba un Brainrot', $esCalc);

        $valuesHtml = (string) $this->get('http://www.sabex.lab/sab-value-list')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<title>(.*?)<\/title>/s', $valuesHtml, $valTitle));
        $decodedValTitle = html_entity_decode($valTitle[1], ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString('SAB Values', $decodedValTitle);
        $this->assertLessThanOrEqual(60, mb_strlen($decodedValTitle));
        $valMetaDesc = (string) $this->extractMetaDescription($valuesHtml);
        $this->assertStringContainsString('SAB trading values', $valMetaDesc);
        $this->assertLessThanOrEqual(150, mb_strlen($valMetaDesc));
        $this->assertSame(1, preg_match('/<h1[^>]*>(.*?)<\/h1>/s', $valuesHtml, $valH1));
        $this->assertStringContainsString('SAB Values', html_entity_decode(strip_tags($valH1[1]), ENT_QUOTES | ENT_HTML5));
        $this->assertStringContainsString('data-rarity-filter="SECRET"', $valuesHtml);
        $this->assertStringContainsString('"@type":"CollectionPage"', $valuesHtml);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $valuesHtml);
        $this->assertStringContainsString('"@type":"ItemList"', $valuesHtml);
        $this->assertStringContainsString('All SAB Values &amp; Brainrot Trading Values', $valuesHtml);
        $this->assertStringContainsString('id="top-values"', $valuesHtml);
        $this->assertStringContainsString('<table', $valuesHtml);
        $this->assertMatchesRegularExpression('/<nav[^>]*aria-label="Value tools"[^>]*>.*?href="[^"]*\/steal-a-brainrot-trading-calculator"[^>]*>.*?Open SAB Trading Calculator/s', $valuesHtml);

        $valueChangesHtml = (string) $this->get('http://www.sabex.lab/value-changes')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<title>(.*?)<\/title>/s', $valueChangesHtml, $vcTitle));
        $decodedVcTitle = html_entity_decode($vcTitle[1], ENT_QUOTES | ENT_HTML5);
        $this->assertSame('SAB Value Changes – Daily Steal a Brainrot Price Trends', $decodedVcTitle);
        $this->assertLessThanOrEqual(60, mb_strlen($decodedVcTitle));
        $this->assertMatchesRegularExpression('/<nav[^>]*aria-label="Value tools"[^>]*>.*?href="[^"]*\/sab-value-list"[^>]*>All SAB Values<\/a>/s', $valueChangesHtml);

        $esValuesHtml = (string) $this->get('http://www.sabex.lab/es/sab-value-list')->assertOk()->getContent();
        $this->assertStringNotContainsString("Today's summary", $esValuesHtml);
        $this->assertStringNotContainsString('Steal a Brainrot Value List FAQ', $esValuesHtml);
        $this->assertStringContainsString('Valores SAB – Roba un Brainrot', $esValuesHtml);
        $this->assertStringContainsString('Resumen de hoy', $esValuesHtml);
        $this->assertStringContainsString('Preguntas Frecuentes sobre Valores SAB', $esValuesHtml);

        $deValuesHtml = (string) $this->get('http://www.sabex.lab/de/sab-value-list')->assertOk()->getContent();
        $this->assertStringNotContainsString("Today's summary", $deValuesHtml);
        $this->assertStringNotContainsString('Steal a Brainrot Value List FAQ', $deValuesHtml);
        $this->assertStringContainsString('SAB Werte – Steal a Brainrot Werteliste', $deValuesHtml);
        $this->assertStringContainsString('Heutige Übersicht', $deValuesHtml);
        $this->assertStringContainsString('FAQ zu Steal a Brainrot Werten', $deValuesHtml);

        $homeHtml = (string) $this->get('http://www.sabex.lab/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<nav[^>]*aria-label="Quick tools"[^>]*>.*?href="[^"]*\/sab-value-list"[^>]*>\s*SAB Values\s*<\/a>/s', $homeHtml);

        $tradingHtml = (string) $this->get('http://www.sabex.lab/trading')->assertOk()->getContent();
        $this->assertStringNotContainsString('What is a Steal a Brainrot exist count?', $tradingHtml);
        $this->assertStringContainsString('How do I find fair Steal a Brainrot trades safely?', $tradingHtml);

        $calcHtml = (string) $this->get('http://www.sabex.lab/steal-a-brainrot-trading-calculator')->assertOk()->getContent();
        $this->assertStringContainsString('SAB Values List', $calcHtml);
        $this->assertSame(1, preg_match('/<title>(.*?)<\/title>/s', $calcHtml, $calcTitle));
        $this->assertSame('Steal a Brainrot Trading Calculator – SAB Values & W/F/L', html_entity_decode($calcTitle[1], ENT_QUOTES | ENT_HTML5));
        $this->assertSame(1, preg_match('/<h1[^>]*>(.*?)<\/h1>/s', $calcHtml, $calcH1));
        $this->assertSame('Steal a Brainrot Trading Calculator', trim(html_entity_decode(strip_tags($calcH1[1]), ENT_QUOTES | ENT_HTML5)));
        $this->assertStringContainsString('SAB / SABR', $calcHtml);
        $this->assertStringContainsString('SABR values', $valuesHtml);

        $expectedValueList = [
            'pt' => ['title' => 'Valores de Roube um Brainrot', 'h1' => 'Valores SAB – Roube um Brainrot'],
            'de' => ['title' => 'SAB Werte', 'h1' => 'SAB Werte – Steal a Brainrot Werteliste'],
            'fr' => ['title' => 'Valeurs Steal a Brainrot', 'h1' => 'Valeurs SAB – Steal a Brainrot'],
            'pl' => ['title' => 'Wartości Steal a Brainrot', 'h1' => 'Wartości SAB – Steal a Brainrot'],
            'ru' => ['title' => 'Цены Укради Брейнрот', 'h1' => 'Цены SAB – Укради Брейнрот'],
            'tr' => ['title' => 'Steal a Brainrot Değerleri', 'h1' => 'SAB Değerleri – Steal a Brainrot'],
        ];
        foreach ($expectedValueList as $locale => $expected) {
            $html = (string) $this->get("http://www.sabex.lab/{$locale}/sab-value-list")->assertOk()->getContent();
            $this->assertSame(1, preg_match('/<title>(.*?)<\/title>/s', $html, $m));
            $title = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
            $this->assertStringContainsString($expected['title'], $title, "{$locale} value-list title mismatch");
            $this->assertLessThanOrEqual(60, mb_strlen($title), "{$locale} value-list title too long: {$title}");
            $this->assertSame(1, preg_match('/<h1[^>]*>(.*?)<\/h1>/s', $html, $hm));
            $h1 = trim(html_entity_decode(strip_tags($hm[1]), ENT_QUOTES | ENT_HTML5));
            $this->assertStringContainsString($expected['h1'], $h1, "{$locale} value-list h1 mismatch");
        }

        $expectedCodes = [
            'es' => 'Códigos Roba un Brainrot',
            'pt' => 'Códigos Roube um Brainrot',
            'de' => 'Steal a Brainrot Codes',
            'fr' => 'Codes Steal a Brainrot',
            'pl' => 'Kody Steal a Brainrot',
            'ru' => 'Коды Укради Брейнрот',
            'tr' => 'Steal a Brainrot Kodları',
        ];
        foreach ($expectedCodes as $locale => $needle) {
            $html = (string) $this->get("http://www.sabex.lab/{$locale}/steal-a-brainrot-codes")->assertOk()->getContent();
            $this->assertSame(1, preg_match('/<title>(.*?)<\/title>/s', $html, $m));
            $title = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
            $this->assertStringContainsString($needle, $title, "{$locale} codes title mismatch");
            $this->assertStringContainsString('DLC', $title, "{$locale} codes title missing DLC");
            $this->assertLessThanOrEqual(65, mb_strlen($title), "{$locale} codes title too long: {$title}");
        }

        $expectedCalcs = [
            'de' => 'Steal a Brainrot Calculator & Werte – SAB Trade W/F/L',
            'fr' => 'Calculateur Trade SAB – Valeurs Steal a Brainrot W/F/L',
            'pl' => 'Steal a Brainrot Kalkulator & Wartości – SAB W/F/L',
            'ru' => 'Калькулятор обменов SAB — Steal a Brainrot',
            'tr' => 'SAB Takas Hesaplayıcısı — Steal a Brainrot',
        ];
        foreach ($expectedCalcs as $locale => $expectedTitle) {
            $html = (string) $this->get("http://www.sabex.lab/{$locale}/steal-a-brainrot-trading-calculator")->assertOk()->getContent();
            $this->assertSame(1, preg_match('/<title>(.*?)<\/title>/s', $html, $m));
            $title = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
            $this->assertSame($expectedTitle, $title, "{$locale} calculator title mismatch");
        }
    }

    private function extractMetaDescription(string $html): string
    {
        if (preg_match('/<meta\s+name="description"\s+content="([^"]*)"/i', $html, $m) === 1) {
            return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
        }

        return '';
    }
}

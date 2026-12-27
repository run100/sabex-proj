<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemObservation;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Models\SeoUser;
use App\Models\SeoValueSource;
use App\Services\Seo\SabMarketValuationService;
use App\Services\Seo\SabPriceHistoryWriter;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabSiteContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\TestCase;

class AdminValuationAndSignalImportTest extends TestCase
{
    use CreatesSabWikiTables;
    use RefreshDatabase;

    /** @var list<string> */
    private array $touchedHistorySlugs = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sab.hosts.www' => 'www.sabex.lab',
            'sab.hosts.admin' => 'x.sabex.lab',
            'sab.admin_allow_ips' => ['127.0.0.1', '::1'],
        ]);
        $this->createSeoTables();

        SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => [
                'site_mode' => SabSiteContext::SITE_MODE_FULL,
            ],
        ]);
        SeoGame::query()->create([
            'seo_site_id' => 1,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);
    }

    protected function tearDown(): void
    {
        $dir = app(SabPriceHistoryWriter::class)->directory();
        foreach (array_unique($this->touchedHistorySlugs) as $slug) {
            File::delete($dir.'/'.$slug.'.json');
        }
        parent::tearDown();
    }

    public function test_primary_value_subquery_uses_base_variant_highest_priority_and_ignores_rainbow_mutation(): void
    {
        $admin = SeoUser::factory()->create();
        $rotSource = SeoValueSource::query()->create([
            'slug' => SabMarketValuationService::SOURCE_ROT_ROCKS,
            'name' => 'Rot Rocks',
            'priority' => 80,
            'enabled' => true,
        ]);
        $marketSource = SeoValueSource::query()->create([
            'slug' => SabMarketValuationService::SOURCE_MARKET_MODEL,
            'name' => 'Market Model',
            'priority' => 90,
            'enabled' => true,
        ]);

        $item = $this->makeItem('dragon-cannelloni', 'Dragon Cannelloni', 'Secret', 250_000_000);
        $base = SeoItemVariant::query()->create([
            'seo_item_id' => $item->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
        ]);
        $rainbow = SeoItemVariant::query()->create([
            'seo_item_id' => $item->id,
            'variant_key' => 'mutation-rainbow',
            'variant_name' => 'Rainbow',
            'variant_type' => 'mutation',
        ]);

        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $base->id,
            'seo_value_source_id' => $rotSource->id,
            'value_normalized' => 3000,
            'currency' => 'ROBUX',
        ]);
        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $rainbow->id,
            'seo_value_source_id' => $rotSource->id,
            'value_normalized' => 30000,
            'currency' => 'ROBUX',
        ]);
        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $base->id,
            'seo_value_source_id' => $marketSource->id,
            'value_normalized' => 3250,
            'currency' => 'ROBUX',
        ]);

        $this->actingAs($admin, 'admin')
            ->getJson('http://x.sabex.lab/api/items')
            ->assertOk()
            ->assertJsonPath('items.0.slug', 'dragon-cannelloni')
            ->assertJsonPath('items.0.primary_value', 3250);
    }

    public function test_admin_can_apply_and_clear_manual_valuation_override_via_patch(): void
    {
        $admin = SeoUser::factory()->create();
        $item = $this->makeItem('dragon-frostini', 'Dragon Frostini', 'Secret', 400_000_000);

        $response = $this->actingAs($admin, 'admin')
            ->patchJson('http://x.sabex.lab/api/items/'.$item->id, [
                'manual_valuation' => [
                    'robux_value' => 22500,
                    'demand' => 'AMAZING',
                    'trend' => 'RISING',
                    'note' => '限量编号 500 人工核验',
                    'mutations' => [
                        'Gold' => 25000,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('item.primary_value', 22500)
            ->assertJsonPath('item.attributes_json.manual_valuation.robux_value', 22500)
            ->assertJsonPath('item.attributes_json.manual_valuation.demand', 'AMAZING')
            ->assertJsonPath('item.attributes_json.manual_valuation.trend', 'RISING');

        $this->assertSame(17, $response->json('item.variants_count'));

        $manualSource = SeoValueSource::query()
            ->where('slug', SabMarketValuationService::SOURCE_MANUAL_OVERRIDE)
            ->firstOrFail();
        $this->assertSame(100, $manualSource->priority);

        $baseVar = SeoItemVariant::query()
            ->where('seo_item_id', $item->id)
            ->where('variant_key', 'base')
            ->firstOrFail();
        $goldVar = SeoItemVariant::query()
            ->where('seo_item_id', $item->id)
            ->where('variant_key', 'mutation-gold')
            ->firstOrFail();

        $this->assertTrue(
            SeoItemObservation::query()
                ->where('seo_item_variant_id', $baseVar->id)
                ->where('seo_value_source_id', $manualSource->id)
                ->where('value_normalized', 22500)
                ->exists()
        );
        $this->assertTrue(
            SeoItemCurrentValue::query()
                ->where('seo_item_variant_id', $goldVar->id)
                ->where('seo_value_source_id', $manualSource->id)
                ->where('value_normalized', 25000)
                ->exists()
        );

        $history = app(SabPriceHistoryWriter::class)->read('dragon-frostini');
        $this->assertNotEmpty($history['variants'][(string) $baseVar->id] ?? []);

        // Clear manual override -> removes manual-override CVs cleanly
        $this->actingAs($admin, 'admin')
            ->patchJson('http://x.sabex.lab/api/items/'.$item->id, [
                'manual_valuation' => [
                    'clear' => true,
                ],
            ])
            ->assertOk();

        $this->assertSame(
            0,
            SeoItemCurrentValue::query()->where('seo_value_source_id', $manualSource->id)->count()
        );
        $this->assertNull(data_get($item->fresh()->attributes_json, 'manual_valuation'));
    }

    public function test_admin_can_import_single_item_shop_signals_and_bulk_market_signals(): void
    {
        $admin = SeoUser::factory()->create();

        $santatron = $this->makeItem('santatron', 'Santatron', 'Secret', 205_000_000, [
            'fandom' => [
                'obtain_raw' => 'Krampus Merchant 7,999 Robux (Limited 2,500 Stock)',
                'status_raw' => 'Unobtainable',
            ],
        ]);
        $profRuby = $this->makeItem('professor-and-ruby', 'Professor and Ruby', 'Secret', 2_400_000);
        $kitsune = $this->makeItem('kitsune', 'Kitsune', 'Secret', 240_000_000, [
            'fandom' => [
                'obtain_raw' => 'Limited DLC Code',
            ],
        ]);

        // 1. Single-item shop_signals PATCH on Santatron
        $this->actingAs($admin, 'admin')
            ->patchJson('http://x.sabex.lab/api/items/'.$santatron->id, [
                'shop_signals' => [
                    ['shop' => 'lolga', 'price_usd' => 19.99, 'in_stock' => false, 'out_days' => 2, 'low_stock' => true],
                    ['shop' => 'p2p', 'price_usd' => 14.50, 'in_stock' => true, 'low_stock' => true, 'sold_7d' => 9],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('item.variants_count', 17);

        $santatron->refresh();
        $this->assertGreaterThan(1500, (int) data_get($santatron->attributes_json, 'market_model.robux_value'));
        $this->assertSame('RISING', data_get($santatron->attributes_json, 'market_model.trend'));

        // Cross-game polluted signal on single-item PATCH returns 422
        $this->actingAs($admin, 'admin')
            ->patchJson('http://x.sabex.lab/api/items/'.$kitsune->id, [
                'shop_signals' => [
                    ['shop' => 'lolga', 'price_usd' => 3.99, 'in_stock' => true, 'game' => 'grow-a-garden'],
                ],
            ])
            ->assertStatus(422);

        // 2. Bulk POST /api/items/bulk with market_signals (supports alias 'Jack and Karen' & filters polluted GAG row)
        $this->actingAs($admin, 'admin')
            ->postJson('http://x.sabex.lab/api/items/bulk', [
                'market_signals' => [
                    [
                        'alias_name' => 'Jack and Karen',
                        'shop' => 'p2p',
                        'price_usd' => 2.25,
                        'in_stock' => true,
                        'sold_7d' => 5,
                    ],
                    [
                        'item_slug' => 'kitsune',
                        'shop' => 'p2p',
                        'price_usd' => 325.00,
                        'in_stock' => true,
                        'low_stock' => true,
                        'sold_7d' => 4,
                    ],
                    [
                        'item_slug' => 'kitsune',
                        'shop' => 'lolga',
                        'price_usd' => 3.99,
                        'game' => 'grow-a-garden',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('updated', 2)
            ->assertJsonPath('signals_accepted', 2)
            ->assertJsonPath('signals_rejected', 1);

        $profRuby->refresh();
        $kitsune->refresh();
        $this->assertSame(188, (int) data_get($profRuby->attributes_json, 'market_model.robux_value'));
        $this->assertGreaterThan(25000, (int) data_get($kitsune->attributes_json, 'market_model.robux_value'));

        // Missing both ids and market_signals returns 422
        $this->actingAs($admin, 'admin')
            ->postJson('http://x.sabex.lab/api/items/bulk', [
                'is_listed' => true,
            ])
            ->assertStatus(422);
    }

    public function test_artisan_market_valuate_command_supports_dry_run_and_persist(): void
    {
        $narwhal = $this->makeItem('narwhal-bros', 'Narwhal Bros', 'Secret', 400_000_000, [
            'fandom' => ['obtain_raw' => 'Christmas Fuse'],
        ]);

        $this->artisan('seo:sab-market-valuate', [
            '--dry-run' => true,
            '--slug' => ['narwhal-bros'],
        ])->assertExitCode(0);

        $this->assertSame(0, SeoItemCurrentValue::query()->count());
        $this->assertNull(data_get($narwhal->fresh()->attributes_json, 'market_model'));

        $this->artisan('seo:sab-market-valuate', [
            '--slug' => ['narwhal-bros'],
            '--skip-catalogs' => true,
        ])->assertExitCode(0);

        $narwhal->refresh()->load('variants.currentValues');
        $this->assertCount(17, $narwhal->variants);
        $this->assertSame(17, SeoItemCurrentValue::query()->count());
        $this->assertGreaterThan(2000, (int) data_get($narwhal->attributes_json, 'market_model.robux_value'));
    }

    /**
     * @param  array<string, mixed>  $attributesJson
     */
    private function makeItem(
        string $slug,
        string $name,
        string $rarity,
        float $baseIncome,
        array $attributesJson = [],
    ): SeoItem {
        $this->touchedHistorySlugs[] = $slug;
        $attributesJson['rot_rocks']['base_income'] = $baseIncome;

        return SeoItem::query()->create([
            'seo_game_id' => 1,
            'slug' => $slug,
            'name' => $name,
            'rarity' => $rarity,
            'description' => '',
            'summary' => '',
            'is_publish_html' => true,
            'is_listed' => true,
            'image_url' => '',
            'local_image_url' => '',
            'avg_coins_raw' => (string) $baseIncome,
            'attributes_json' => $attributesJson,
            'sort_order' => 0,
        ]);
    }
}

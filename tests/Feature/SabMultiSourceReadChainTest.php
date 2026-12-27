<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemObservation;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Models\SeoValueSource;
use App\Services\Seo\SabCalculatorCatalogService;
use App\Services\Seo\SabCanonicalValueResolver;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabValueChangesService;
use App\Services\Seo\SabWikiCatalogService;
use App\Services\Trades\BrainrotCatalogService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\TestCase;

class SabMultiSourceReadChainTest extends TestCase
{
    use CreatesSabWikiTables;

    private SeoSite $site;

    private SeoGame $game;

    /** @var array<string, SeoValueSource> */
    private array $sources = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['sab.hosts.www' => 'www.sabex.lab']);
        Cache::flush();
        $this->createSeoTables();
        if (! Schema::hasColumn('seo_items', 'trend_label')) {
            Schema::table('seo_items', function (Blueprint $table): void {
                $table->string('trend_label')->nullable();
            });
        }

        File::deleteDirectory(SabCalculatorCatalogService::rootPath());
        File::delete([
            SabWikiCatalogService::path(),
            SabWikiCatalogService::path().'.gz',
            storage_path('app/seo/sab-price-history/krampus.json'),
            storage_path('app/seo/sab-price-history/strawberry-elephant.json'),
        ]);

        $this->site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'settings_json' => [],
        ]);
        $this->game = SeoGame::query()->create([
            'seo_site_id' => $this->site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);

        $this->sources['manual-override'] = SeoValueSource::query()->create([
            'slug' => 'manual-override',
            'name' => 'Manual Override',
            'priority' => 100,
            'enabled' => true,
        ]);
        $this->sources['sabex-market-model'] = SeoValueSource::query()->create([
            'slug' => 'sabex-market-model',
            'name' => 'SAB Market Model',
            'priority' => 90,
            'enabled' => true,
        ]);
        $this->sources['rot-rocks-calculator'] = SeoValueSource::query()->create([
            'slug' => 'rot-rocks-calculator',
            'name' => 'rot.rocks calculator',
            'priority' => 80,
            'enabled' => true,
        ]);
        $this->sources['moonvalues'] = SeoValueSource::query()->create([
            'slug' => 'moonvalues',
            'name' => 'MoonValues',
            'priority' => 3,
            'enabled' => true,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(SabCalculatorCatalogService::rootPath());
        File::delete([
            SabWikiCatalogService::path(),
            SabWikiCatalogService::path().'.gz',
            storage_path('app/seo/sab-price-history/krampus.json'),
            storage_path('app/seo/sab-price-history/strawberry-elephant.json'),
        ]);
        SabValueChangesService::forgetCache($this->game->id ?? null);
        parent::tearDown();
    }

    public function test_resolver_prioritizes_value_sources_and_falls_back_when_disabled_or_missing(): void
    {
        $item = SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
            'slug' => 'priority-item',
            'name' => 'Priority Item',
            'rarity' => 'Secret',
            'is_listed' => true,
            'is_publish_html' => true,
            'trend_label' => 'lowering',
            'attributes_json' => [
                'manual_valuation' => ['robux_value' => 950, 'demand' => 'amazing', 'trend' => 'rising'],
                'market_model' => ['robux_value' => 720, 'demand' => 'high', 'trend' => 'stable'],
                'rot_rocks' => ['robux_value' => 500, 'demand' => 'normal', 'trend' => 'lowering'],
            ],
        ]);
        $base = SeoItemVariant::query()->create([
            'seo_item_id' => $item->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);

        $this->attachCurrentValue($base, 'moonvalues', 300, 'LOW');
        $this->attachCurrentValue($base, 'rot-rocks-calculator', 500, 'NORMAL');
        $this->attachCurrentValue($base, 'sabex-market-model', 720, 'HIGH');
        $manualCv = $this->attachCurrentValue($base, 'manual-override', 950, 'AMAZING');

        $item->load('variants.currentValues.source');
        $resolved = SabCanonicalValueResolver::resolveVariantCurrentValue($item->variants->first());
        $this->assertNotNull($resolved);
        $this->assertSame('manual-override', $resolved->source->slug);
        $this->assertSame(950.0, (float) $resolved->value_normalized);
        $this->assertSame('AMAZING', SabCanonicalValueResolver::resolveItemDemand($item, $resolved));
        $this->assertSame('RISING', SabCanonicalValueResolver::resolveItemTrend($item));

        // Disable manual-override source -> must fall back to sabex-market-model (720)
        $this->sources['manual-override']->update(['enabled' => false]);
        $item->unsetRelation('variants');
        $item->load('variants.currentValues.source');
        $resolvedAfterDisable = SabCanonicalValueResolver::resolveVariantCurrentValue($item->variants->first());
        $this->assertNotNull($resolvedAfterDisable);
        $this->assertSame('sabex-market-model', $resolvedAfterDisable->source->slug);
        $this->assertSame(720.0, SabRenderService::valueListValueForItem($item));
        $this->assertSame('HIGH', SabCanonicalValueResolver::resolveItemDemand($item, $resolvedAfterDisable));

        // Remove manual & market CVs -> falls back to rot-rocks-calculator (500), then moonvalues (300)
        $manualCv->delete();
        SeoItemCurrentValue::query()
            ->where('seo_item_variant_id', $base->id)
            ->where('seo_value_source_id', $this->sources['sabex-market-model']->id)
            ->delete();
        $item->unsetRelation('variants');
        $item->load('variants.currentValues.source');
        $this->assertSame(500.0, SabRenderService::valueListValueForItem($item));

        SeoItemCurrentValue::query()
            ->where('seo_item_variant_id', $base->id)
            ->where('seo_value_source_id', $this->sources['rot-rocks-calculator']->id)
            ->delete();
        $item->unsetRelation('variants');
        $item->load('variants.currentValues.source');
        $this->assertSame(300.0, SabRenderService::valueListValueForItem($item));

        // Attribute fallback order for trend when manual & market trend are absent: trend_label -> rot_rocks.trend
        $item->update([
            'attributes_json' => [
                'rot_rocks' => ['robux_value' => 500, 'demand' => 'low', 'trend' => 'rising'],
            ],
        ]);
        $this->assertSame('LOWERING', SabCanonicalValueResolver::resolveItemTrend($item->fresh()));
    }

    public function test_new_item_without_rot_id_admits_standard_16_mutations_parses_compact_income_and_blocks_dirty_trait_rows(): void
    {
        $krampus = SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
            'slug' => 'krampus',
            'name' => 'Krampus',
            'rarity' => 'og',
            'total_exists' => 420,
            'is_listed' => true,
            'is_publish_html' => true,
            'avg_coins_raw' => '57.5M/s',
            'attributes_json' => [
                'fandom' => [
                    'source_url' => 'https://stealabrainrot.fandom.com/wiki/Krampus',
                ],
                'market_model' => [
                    'robux_value' => 1850,
                    'demand' => 'HIGH',
                    'trend' => 'RISING',
                ],
            ],
        ]);

        $base = SeoItemVariant::query()->create([
            'seo_item_id' => $krampus->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);
        $this->attachCurrentValue($base, 'sabex-market-model', 1850, 'HIGH');

        $gold = SeoItemVariant::query()->create([
            'seo_item_id' => $krampus->id,
            'variant_key' => 'mutation-gold',
            'variant_name' => 'Gold',
            'mutation_name' => 'Gold',
            'variant_type' => 'mutation',
            'multiplier' => 1.25,
            'attributes_json' => [],
        ]);
        $this->attachCurrentValue($gold, 'sabex-market-model', 2300, 'HIGH');

        $yinYang = SeoItemVariant::query()->create([
            'seo_item_id' => $krampus->id,
            'variant_key' => 'mutation-yin-yang',
            'variant_name' => 'Yin Yang',
            'mutation_name' => 'Yin Yang',
            'variant_type' => 'mutation',
            'multiplier' => 4.0,
            'attributes_json' => ['catalog_source' => 'sabex-market-model'],
        ]);
        $this->attachCurrentValue($yinYang, 'sabex-market-model', 7400, 'AMAZING');

        $rainbow = SeoItemVariant::query()->create([
            'seo_item_id' => $krampus->id,
            'variant_key' => 'mutation-rainbow',
            'variant_name' => 'Rainbow',
            'mutation_name' => 'Rainbow',
            'variant_type' => 'mutation',
            'multiplier' => 10.0,
            'attributes_json' => [],
        ]);
        $this->attachCurrentValue($rainbow, 'manual-override', 20000, 'AMAZING');
        $this->attachCurrentValue($rainbow, 'sabex-market-model', 18500, 'HIGH');

        // Dirty rows that MUST be blocked:
        // 1) Combo "-1-trait" and "+ 1 Trait" rows
        SeoItemVariant::query()->create([
            'seo_item_id' => $krampus->id,
            'variant_key' => 'mutation-cyber-1-trait',
            'variant_name' => 'Cyber + 1 Trait',
            'mutation_name' => 'Cyber + 1 Trait',
            'variant_type' => 'mutation',
            'multiplier' => 5.0,
            'attributes_json' => ['rot_id' => 'legacy-combo-rot-id'],
        ]);
        SeoItemVariant::query()->create([
            'seo_item_id' => $krampus->id,
            'variant_key' => 'mutation-gold-combo',
            'variant_name' => 'Gold 1 Trait',
            'mutation_name' => 'Gold 1 Trait',
            'variant_type' => 'mutation',
            'multiplier' => 2.0,
        ]);
        // 2) Duplicate Default row
        SeoItemVariant::query()->create([
            'seo_item_id' => $krampus->id,
            'variant_key' => 'mutation-default',
            'variant_name' => 'Default',
            'mutation_name' => 'Default',
            'variant_type' => 'mutation',
            'multiplier' => 1.0,
        ]);
        // 3) Mis-tagged trait rows (like strawberry-elephant's 21 trait rows stored as variant_type=mutation with empty trait_name)
        foreach (['Bunny Ears', 'Witch Hat', 'Cometstruck', 'Jackolantern Pet'] as $misTaggedTrait) {
            SeoItemVariant::query()->create([
                'seo_item_id' => $krampus->id,
                'variant_key' => 'mutation-'.strtolower(str_replace(' ', '-', $misTaggedTrait)),
                'variant_name' => $misTaggedTrait,
                'mutation_name' => $misTaggedTrait,
                'trait_name' => '',
                'variant_type' => 'mutation',
                'multiplier' => 1.5,
                'attributes_json' => [],
            ]);
        }

        // Verify all 16 standard non-Default mutation slugs pass admission
        foreach (SabCanonicalValueResolver::STANDARD_MUTATION_SLUGS as $stdSlug) {
            $probe = new SeoItemVariant([
                'variant_key' => 'mutation-'.$stdSlug,
                'variant_name' => ucwords(str_replace('-', ' ', $stdSlug)),
                'mutation_name' => ucwords(str_replace('-', ' ', $stdSlug)),
                'variant_type' => 'mutation',
                'trait_name' => '',
                'attributes_json' => [],
            ]);
            $this->assertTrue(
                SabCanonicalValueResolver::isCatalogMutationVariant($probe),
                "Standard mutation {$stdSlug} should be admitted without rot_id",
            );
        }

        $krampus->load('variants.currentValues.source');
        $renderService = app(SabRenderService::class);

        // 1. SabRenderService::calculatorData & compact income parsing ("57.5M/s" => 57,500,000)
        $calcPayload = $renderService->calculatorData(collect([$krampus]), $this->site);
        $this->assertCount(1, $calcPayload['brainrots']);
        $calcRow = $calcPayload['brainrots'][0];
        $this->assertSame(57_500_000.0, (float) $calcRow['baseIncome']);
        $this->assertSame(1850.0, (float) $calcRow['robuxValue']);
        $this->assertSame('HIGH', $calcRow['demand']);
        $this->assertSame('RISING', $calcRow['trend']);
        $calcMutNames = array_column($calcRow['mutations'], 'name');
        $this->assertSame(['Default', 'Gold', 'Rainbow', 'Yin Yang'], $calcMutNames);
        $rainbowMut = collect($calcRow['mutations'])->firstWhere('name', 'Rainbow');
        $this->assertSame(20000.0, (float) $rainbowMut['robuxValue']);

        // 2. SabRenderService::itemMutationPricePayload
        $mutPricePayload = $renderService->itemMutationPricePayload($krampus);
        $this->assertNotNull($mutPricePayload);
        $this->assertSame(57_500_000.0, (float) $mutPricePayload['baseIncome']);
        $this->assertSame(1850.0, (float) $mutPricePayload['baseRobuxValue']);
        $this->assertSame(['Default', 'Gold', 'Rainbow', 'Yin Yang'], array_column($mutPricePayload['mutations'], 'name'));

        // 3. SabCalculatorCatalogService::publish (bootstrap, chunk, and value-list.json)
        $published = app(SabCalculatorCatalogService::class)->publish($this->site, $this->game);
        $this->assertSame(1, $published['items']);
        $this->assertSame(4, $published['mutations']);
        $this->assertSame(1, $published['value_list_rows']);
        $valueList = SabCalculatorCatalogService::readValueList();
        $this->assertNotNull($valueList);
        $this->assertSame('Krampus', $valueList['rows'][0]['n']);
        $this->assertSame(1850.0, (float) $valueList['rows'][0]['cvn']);
        $this->assertSame('OG', $valueList['rows'][0]['r']);
        $this->assertSame(['Default', 'Gold', 'Yin Yang', 'Rainbow'], $valueList['rows'][0]['mut']);

        // 4. BrainrotCatalogService (Trades posting catalog)
        $tradeOptions = app(BrainrotCatalogService::class)->getTradeOptions('krampus');
        $this->assertSame(1850.0, (float) $tradeOptions['current_value']);
        $this->assertSame(57_500_000.0, (float) $tradeOptions['income']);
        $this->assertSame('HIGH', $tradeOptions['demand']);
        $tradeMutNames = array_column($tradeOptions['mutations'], 'name');
        $this->assertSame(['Default', 'Gold', 'Yin Yang', 'Rainbow'], $tradeMutNames);

        // 5. Product detail page SSR rendering (OG badge, multi-source value, mutation tabs, AdSense intact)
        $response = $this->get('http://www.sabex.lab/products/krampus');
        $response->assertOk();
        $html = (string) $response->getContent();
        $this->assertStringContainsString('1,850', $html);
        $this->assertStringContainsString('ROBUX', $html);
        $this->assertStringContainsString('>OG<', $html);
        $this->assertStringContainsString('Yin Yang', $html);
        $this->assertStringNotContainsString('Bunny Ears', $html);
        $this->assertStringNotContainsString('Cyber + 1 Trait', $html);
        $this->assertStringContainsString('adsbygoogle.js?client=ca-pub-4457622474147266', $html);
    }

    public function test_value_changes_tracks_cross_source_observations_and_faq_top_items_aggregate_by_highest_priority_source(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));

        $dragon = SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
            'slug' => 'dragon-frostini',
            'name' => 'Dragon Frostini',
            'rarity' => 'Secret',
            'is_listed' => true,
            'is_publish_html' => true,
            'avg_coins_raw' => '12.5B/s',
        ]);
        $dragonBase = SeoItemVariant::query()->create([
            'seo_item_id' => $dragon->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);
        // rot-rocks had 99,000, but manual-override calibrated it down to 1,200
        $this->attachCurrentValue($dragonBase, 'rot-rocks-calculator', 99000, 'HIGH');
        $this->attachCurrentValue($dragonBase, 'manual-override', 1200, 'HIGH');

        $santatron = SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
            'slug' => 'santatron',
            'name' => 'Santatron',
            'rarity' => 'Secret',
            'is_listed' => true,
            'is_publish_html' => true,
            'avg_coins_raw' => '5M/s',
        ]);
        $santaBase = SeoItemVariant::query()->create([
            'seo_item_id' => $santatron->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);
        $this->attachCurrentValue($santaBase, 'sabex-market-model', 5000, 'AMAZING');

        // Cross-source observation window: day -2 from rot-rocks-calculator (1000) -> day -1 from sabex-market-model (1250)
        SeoItemObservation::query()->create([
            'seo_item_variant_id' => $santaBase->id,
            'seo_value_source_id' => $this->sources['rot-rocks-calculator']->id,
            'observed_at' => Carbon::parse('2026-12-18 08:00:00'),
            'value_raw' => '1000',
            'value_normalized' => 1000,
            'currency' => 'ROBUX',
            'demand' => 'NORMAL',
        ]);
        SeoItemObservation::query()->create([
            'seo_item_variant_id' => $santaBase->id,
            'seo_value_source_id' => $this->sources['sabex-market-model']->id,
            'observed_at' => Carbon::parse('2026-12-19 08:00:00'),
            'value_raw' => '1250',
            'value_normalized' => 1250,
            'currency' => 'ROBUX',
            'demand' => 'AMAZING',
        ]);

        SabValueChangesService::forgetCache($this->game->id);
        $changesService = app(SabValueChangesService::class);
        $changes = $changesService->changes(7);
        $this->assertCount(1, $changes);
        $this->assertSame('santatron', $changes[0]['itemSlug']);
        $this->assertSame(1000.0, $changes[0]['beforeValue']);
        $this->assertSame(1250.0, $changes[0]['afterValue']);
        $this->assertSame(250.0, $changes[0]['delta']);
        $this->assertSame('+25%', $changes[0]['deltaPctLabel']);
        $this->assertSame('SAB Market Model', $changes[0]['sourceLabel']);
        $this->assertNotNull($changesService->latestObservedAt(7));

        // Verify Value List SSR FAQ Top Items ranks Santatron (5,000) above Dragon Frostini (1,200 manual-override, NOT 99,000)
        $valueListContext = app(SabRenderService::class)->valueListViewContext();
        $q2Answer = collect($valueListContext['valueListFaqItems'])->firstWhere('question', 'What is the most valuable Brainrot right now?')['answer'] ?? '';
        $this->assertStringContainsString('Santatron</a> (5,000 ROBUX)', $q2Answer);
        $this->assertStringContainsString('Dragon Frostini</a> (1,200 ROBUX)', $q2Answer);
        $this->assertStringNotContainsString('99,000', $q2Answer);
        $this->assertLessThan(strpos($q2Answer, 'Dragon Frostini'), strpos($q2Answer, 'Santatron'));
    }

    public function test_canonical_slug_map_unpublished_404_og_label_and_like_wildcard_escape(): void
    {
        $this->assertSame('OG', SabRenderService::canonicalRarityLabel('og'));
        $this->assertSame('OG', SabRenderService::canonicalRarityLabel('OG'));
        $this->assertSame('Brainrot God', SabRenderService::canonicalRarityLabel('brainrot god'));

        $expectedMap = [
            'liril-laril' => 'lirili-larila',
            'cornetto-morsetto' => 'conetto-morsetto',
            'noo-my-examine' => 'noo-my-examen',
            'yess-my-examine' => 'yess-my-examen',
            'vampira-cappuccina' => 'vampira-cappucina',
            'trenoturbo-axolotrico-9000' => 'trenotubo-axolotrico-9000',
            'beluga-beluga' => 'belula-beluga',
            'ganganzelli-turlala' => 'ganganzelli-trulala',
            'brunito-mars' => 'brunito-marsito',
            'burguro-and-fryuro-outdated' => 'burguro-and-fryuro',
            'brr-es-teh-patapim' => 'brr-es-teh-patipum',
            'christmasmamat' => 'chrismasmamat',
            'kerkerkar-kurkur' => 'karkerkar-kurkur',
            'nooo-my-present' => 'noo-my-present',
            'ombrello-topolini' => 'ombrello-topolino',
            'piccionetta-macchina' => 'piccionetta-machina',
        ];
        foreach ($expectedMap as $legacySlug => $canonicalSlug) {
            $this->assertSame($canonicalSlug, SabRenderService::productPublicSlug($legacySlug));
        }
        // Distinct character must remain untouched
        $this->assertSame('piccione-macchina', SabRenderService::productPublicSlug('piccione-macchina'));

        // Unpublished item and suppressed non-character / empty shell slugs must return 404
        SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
            'slug' => 'hidden-draft-item',
            'name' => 'Hidden Draft Item',
            'is_listed' => false,
            'is_publish_html' => false,
        ]);
        SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
            'slug' => 'flying-bee',
            'name' => 'Flying Bee',
            'rarity' => 'Gear',
            'is_listed' => true,
            'is_publish_html' => true,
        ]);
        SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
            'slug' => 'aura-farm-boat',
            'name' => 'Aura Farm Boat',
            'is_listed' => true,
            'is_publish_html' => true,
        ]);

        $this->get('http://www.sabex.lab/products/hidden-draft-item')->assertNotFound();
        $this->get('http://www.sabex.lab/products/flying-bee')->assertNotFound();
        $this->get('http://www.sabex.lab/products/aura-farm-boat')->assertNotFound();

        // LIKE wildcard escape check in BrainrotCatalogService::searchBrainrots
        SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
            'slug' => 'narwhal-bros',
            'name' => 'Narwhal Bros',
            'is_listed' => true,
            'is_publish_html' => true,
        ]);
        $catalog = app(BrainrotCatalogService::class);
        $this->assertSame([], $catalog->searchBrainrots('%'));
        $this->assertSame([], $catalog->searchBrainrots('_'));
        $found = $catalog->searchBrainrots('narwhal');
        $this->assertCount(1, $found);
        $this->assertSame('narwhal-bros', $found[0]['slug']);
    }

    private function attachCurrentValue(
        SeoItemVariant $variant,
        string $sourceSlug,
        float $value,
        string $demand,
    ): SeoItemCurrentValue {
        return SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $variant->id,
            'seo_value_source_id' => $this->sources[$sourceSlug]->id,
            'collected_at' => now(),
            'changed_at' => now(),
            'value_raw' => (string) $value,
            'value_normalized' => $value,
            'currency' => 'ROBUX',
            'demand' => $demand,
        ]);
    }
}

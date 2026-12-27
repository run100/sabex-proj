<?php

namespace Tests\Unit;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Models\SeoValueSource;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabThinItemEnricherService;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\TestCase;

class SabThinItemEnricherServiceTest extends TestCase
{
    use CreatesSabWikiTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSeoTables();
    }

    public function test_enriches_empty_and_short_items_preserves_long_descriptions_and_is_idempotent(): void
    {
        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB Exist Count',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => SabRenderService::defaultSiteSettings(),
        ]);

        $game = SeoGame::query()->create([
            'seo_site_id' => $site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);

        $source = SeoValueSource::query()->create([
            'slug' => 'sabex-market-model',
            'name' => 'SABEX Market Model',
            'priority' => 90,
            'enabled' => true,
        ]);

        $emptyItem = SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'alpha-empty',
            'name' => 'Alpha Empty',
            'rarity' => 'Brainrot God',
            'description' => '',
            'summary' => '',
            'is_publish_html' => true,
            'is_listed' => true,
            'attributes_json' => [
                'rot_rocks' => ['base_cost' => 1000, 'base_income' => 100],
                'manual_update' => ['obtain_method' => 'Red Carpet'],
            ],
        ]);

        $shortPriced = SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'beta-priced',
            'name' => 'Beta Priced',
            'rarity' => 'Secret',
            'description' => 'Beta Priced is a Secret Brainrot. Community trade value is pending market observation.',
            'summary' => 'Existing summary must stay unchanged.',
            'is_publish_html' => true,
            'is_listed' => true,
            'total_exists' => 420,
            'attributes_json' => [
                'rot_rocks' => ['base_cost' => 500000, 'base_income' => 50000],
            ],
        ]);
        $baseVar = SeoItemVariant::query()->create([
            'seo_item_id' => $shortPriced->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
        ]);
        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $baseVar->id,
            'seo_value_source_id' => $source->id,
            'value_normalized' => 1200,
            'demand' => 'HIGH',
            'currency' => 'ROBUX',
        ]);

        $longDesc = implode(' ', array_fill(0, 65, 'verified'));
        $longItem = SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'gamma-long',
            'name' => 'Gamma Long',
            'rarity' => 'Mythic',
            'description' => $longDesc,
            'summary' => 'Already complete summary.',
            'is_publish_html' => true,
            'is_listed' => true,
        ]);

        $service = app(SabThinItemEnricherService::class);
        $dry = $service->enrich(['dry_run' => true, 'min_words' => 55]);
        $this->assertSame(3, $dry['scanned']);
        $this->assertSame(2, $dry['descriptions_updated']);
        $this->assertSame(1, $dry['summaries_updated']);
        $this->assertSame('', $emptyItem->fresh()->description);

        $first = $service->enrich(['min_words' => 55]);
        $this->assertSame(2, $first['descriptions_updated']);
        $this->assertSame(1, $first['summaries_updated']);

        $emptyItem->refresh();
        $this->assertGreaterThanOrEqual(55, str_word_count($emptyItem->description));
        $this->assertStringContainsString('Red Carpet', $emptyItem->description);
        $this->assertStringContainsString('$1K', $emptyItem->description);
        $this->assertStringContainsString('$100/s', $emptyItem->description);
        $this->assertNotSame('', trim($emptyItem->summary));

        $shortPriced->refresh();
        $this->assertGreaterThanOrEqual(55, str_word_count($shortPriced->description));
        $this->assertStringContainsString('1,200 ROBUX', $shortPriced->description);
        $this->assertStringNotContainsString('pending market observation', strtolower($shortPriced->description));
        $this->assertSame('Existing summary must stay unchanged.', $shortPriced->summary);

        $longItem->refresh();
        $this->assertSame($longDesc, $longItem->description);
        $this->assertSame('Already complete summary.', $longItem->summary);

        // Idempotent second run
        $second = $service->enrich(['min_words' => 55]);
        $this->assertSame(0, $second['descriptions_updated']);
        $this->assertSame(0, $second['summaries_updated']);
    }
}

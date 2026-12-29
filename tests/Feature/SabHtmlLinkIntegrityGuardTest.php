<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Models\SeoValueSource;
use App\Services\Seo\SabCalculatorCatalogService;
use App\Services\Seo\SabExistCountCatalogService;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabRotCalculatorSyncService;
use App\Services\Seo\SabWikiCatalogService;
use App\Support\TradeSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\Concerns\CreatesTradeTables;
use Tests\TestCase;

class SabHtmlLinkIntegrityGuardTest extends TestCase
{
    use CreatesSabWikiTables;
    use CreatesTradeTables;

    /**
     * @var list<string>
     */
    private const CORE_PUBLIC_ROUTES = [
        '/',
        '/sab-value-list',
        '/pt/sab-value-list',
        '/sab-exist-count-list',
        '/exist-count-gallery',
        '/steal-a-brainrot-trading-calculator',
        '/steal-a-brainrot-codes',
        '/wiki',
        '/wiki/steal-a-brainrot-rebirth-list',
        '/wiki/all-secret-brainrots',
        '/wiki/all-rare-brainrots',
        '/wiki/admin-abuse',
        '/products/speed-hero',
        '/trading',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sab.hosts.www' => 'www.sabex.lab',
            'services.roblox.client_id' => 'test-roblox-client-id',
            'services.roblox.client_secret' => 'test-roblox-client-secret',
        ]);
        Cache::flush();
        $this->createSeoTables();
        $this->createTradeTables();
        File::delete([
            SabWikiCatalogService::path(),
            SabWikiCatalogService::path().'.gz',
            SabExistCountCatalogService::path(),
            SabExistCountCatalogService::path().'.gz',
        ]);

        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => [],
        ]);
        $game = SeoGame::query()->create([
            'seo_site_id' => $site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);
        $source = SeoValueSource::query()->create([
            'slug' => SabRotCalculatorSyncService::SOURCE_SLUG,
            'name' => 'Rot Rocks Calculator',
            'url' => 'https://rot.rocks/trading/calculator',
            'parser_type' => 'json_api',
            'priority' => 80,
            'is_primary_source' => false,
            'enabled' => true,
        ]);

        $secretItem = SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'speed-hero',
            'name' => 'Speed Hero',
            'rarity' => 'Secret',
            'total_exists' => 50,
            'is_listed' => true,
            'is_publish_html' => true,
            'image_url' => 'https://example.com/speed-hero.png',
            'local_image_url' => 'static/img/trades-default-avatar.webp',
            'avg_coins_raw' => '100',
            'attributes_json' => [
                'rot_rocks' => [
                    'base_income' => 100,
                    'robux_value' => 500,
                    'demand' => 'HIGH',
                    'trend' => 'rising',
                ],
            ],
            'sort_order' => 10,
        ]);
        $base = SeoItemVariant::query()->create([
            'seo_item_id' => $secretItem->id,
            'variant_key' => 'base',
            'variant_name' => 'Base',
            'variant_type' => 'base',
            'multiplier' => 1,
        ]);
        SeoItemCurrentValue::query()->create([
            'seo_item_variant_id' => $base->id,
            'seo_value_source_id' => $source->id,
            'value_raw' => '500',
            'value_normalized' => 500,
            'demand' => 'HIGH',
            'currency' => 'ROBUX',
        ]);

        SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'rare-starter',
            'name' => 'Rare Starter',
            'rarity' => 'Rare',
            'total_exists' => 500,
            'is_listed' => true,
            'is_publish_html' => true,
            'image_url' => 'https://example.com/rare-starter.png',
            'local_image_url' => '',
            'avg_coins_raw' => '25',
            'sort_order' => 20,
        ]);

        $this->artisan('seo:sab-wiki-catalog')->assertSuccessful();
        $this->artisan('seo:sab-exist-count-refresh')->assertSuccessful();
        $this->artisan('seo:sab-calculator-catalog')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        File::delete([
            SabWikiCatalogService::path(),
            SabWikiCatalogService::path().'.gz',
            SabExistCountCatalogService::path(),
            SabExistCountCatalogService::path().'.gz',
        ]);
        File::deleteDirectory(SabCalculatorCatalogService::rootPath());
        TradeSchema::forgetCache();
        parent::tearDown();
    }

    public function test_public_pages_render_valid_links_without_html_escaped_attributes(): void
    {
        foreach (self::CORE_PUBLIC_ROUTES as $path) {
            $html = (string) $this->get('http://www.sabex.lab'.$path)->assertOk()->getContent();

            $this->assertDoesNotMatchRegularExpression(
                '/(?:href|src|action)=&(?:quot|#0*34|#x0*22);/i',
                $html,
                "{$path} rendered an HTML-escaped attribute quote (double-escaped Blade attribute bug).",
            );
            $this->assertDoesNotMatchRegularExpression(
                '/\bhref="[^"]*(?:&quot;|%22)/i',
                $html,
                "{$path} rendered an href attribute containing encoded quotes.",
            );
        }

        foreach (['/sab-value-list', '/pt/sab-value-list'] as $valueListPath) {
            $html = (string) $this->get('http://www.sabex.lab'.$valueListPath)->assertOk()->getContent();
            $this->assertStringContainsString(
                '<a class="sab-vl-card" href="/products/speed-hero">',
                $html,
                "{$valueListPath} SSR card must render a clickable unescaped product href.",
            );
        }

        $existListHtml = (string) $this->get('http://www.sabex.lab/sab-exist-count-list')->assertOk()->getContent();
        $this->assertStringContainsString('SAB Exist Count Supply Table', $existListHtml);

        $galleryHtml = (string) $this->get('http://www.sabex.lab/exist-count-gallery')->assertOk()->getContent();
        $this->assertStringContainsString('Proof &amp; Screenshots Gallery', $galleryHtml);
    }

    public function test_public_pages_do_not_expose_crawlable_oauth_start_links_and_mark_auth_links_nofollow(): void
    {
        foreach (self::CORE_PUBLIC_ROUTES as $path) {
            $html = (string) $this->get('http://www.sabex.lab'.$path)->assertOk()->getContent();

            $this->assertDoesNotMatchRegularExpression(
                '/<a\b[^>]*\bhref="[^"]*\/auth\/roblox\?[^"]*start=1/i',
                $html,
                "{$path} must not expose a crawlable /auth/roblox?start=1 anchor tag.",
            );

            $this->assertStringContainsString(
                '<button type="button" class="trades-auth-modal__roblox" data-roblox-start-url="',
                $html,
                "{$path} auth modal must use a button with data-roblox-start-url instead of a crawlable anchor.",
            );

            preg_match_all('/<a\b[^>]*\bhref="[^"]*\/auth\/[^"]*"[^>]*>/i', $html, $matches);
            foreach ($matches[0] as $anchorTag) {
                $this->assertMatchesRegularExpression(
                    '/\brel="[^"]*\bnofollow\b/i',
                    $anchorTag,
                    "{$path} contains an /auth/ anchor missing rel=\"nofollow\": {$anchorTag}",
                );
            }
        }
    }

    public function test_blade_templates_do_not_echo_attribute_strings_with_escaped_braces(): void
    {
        $violations = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            if (! preg_match_all('/(?:@php\b(.*?)@endphp|<\?php\b(.*?)\?>)/s', $content, $phpBlocks)) {
                continue;
            }
            $phpCode = implode("\n", array_merge($phpBlocks[1], $phpBlocks[2]));
            if (! preg_match_all('/\$([a-zA-Z_][a-zA-Z0-9_]*)\s*=\s*[^;]*[\'"]\s*(?:href|src|action)=\\\\?["\']/', $phpCode, $varMatches)) {
                continue;
            }

            foreach (array_unique($varMatches[1]) as $varName) {
                if (preg_match('/\{\{\s*\$'.preg_quote($varName, '/').'\s*\}\}/', $content) === 1) {
                    $violations[] = str_replace(base_path().'/', '', $file->getPathname()).': {{ $'.$varName.' }}';
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            'Blade templates must not assign href/src/action attribute strings and echo them via {{ $var }}: '.implode(', ', $violations),
        );
    }
}

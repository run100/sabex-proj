<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemVariant;
use App\Models\SeoNewsArticle;
use App\Models\SeoSite;
use App\Models\SeoValueSource;
use App\Services\Seo\SabCalculatorCatalogService;
use App\Services\Seo\SabExistCountCatalogService;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabRotCalculatorSyncService;
use App\Services\Seo\SabWikiCatalogService;
use App\Support\TradeSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\Concerns\CreatesTradeTables;
use Tests\TestCase;

class SabPageSpeedOptimizationTest extends TestCase
{
    use CreatesSabWikiTables;
    use CreatesTradeTables;

    private SeoSite $site;

    private SeoGame $game;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sab.hosts.www' => 'www.sabex.lab']);
        Cache::flush();
        $this->createSeoTables();
        $this->createTradeTables();
        File::delete([
            SabWikiCatalogService::path(),
            SabWikiCatalogService::path().'.gz',
            SabExistCountCatalogService::path(),
            SabExistCountCatalogService::path().'.gz',
        ]);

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
        $source = SeoValueSource::query()->create([
            'slug' => SabRotCalculatorSyncService::SOURCE_SLUG,
            'name' => 'Rot Rocks Calculator',
            'url' => 'https://rot.rocks/trading/calculator',
            'parser_type' => 'json_api',
            'priority' => 80,
            'is_primary_source' => false,
            'enabled' => true,
        ]);

        $item = SeoItem::query()->create([
            'seo_game_id' => $this->game->id,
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
            'seo_item_id' => $item->id,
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

    public function test_head_omits_plausible_keeps_adsense_and_deduplicates_hints(): void
    {
        $response = $this->get('http://www.sabex.lab/');
        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringNotContainsString('plausible.io', $html);
        $this->assertStringNotContainsString('pa-NUDSkavkE3bg6gznQg0cC.js', $html);
        $this->assertStringContainsString('https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-4457622474147266', $html);
        $this->assertSame(1, substr_count($html, 'rel="preconnect" href="https://pagead2.googlesyndication.com"'));
        $this->assertStringNotContainsString('rel="preload" href="/static/css/sabexistcount.css" as="style"', $html);
        $this->assertStringContainsString('/static/css/sab-chrome.css?v=', $html);
        $this->assertStringNotContainsString('<link rel="stylesheet" href="/static/css/sab-tokens.css', $html);
        $this->assertStringContainsString('--sab-bg:', $html);
        $this->assertStringContainsString('fetchpriority="high"', $html);
    }

    public function test_trading_layout_drops_vue_and_element_plus_and_defers_toast(): void
    {
        $response = $this->get('http://www.sabex.lab/trading');
        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringNotContainsString('element-plus', $html);
        $this->assertStringNotContainsString('vue.global.prod.js', $html);
        $this->assertStringNotContainsString('vue-sonner', $html);
        $this->assertSame(1, preg_match('/<script[^>]+trades-ui\.js[^>]+defer[^>]*>/i', $html));
    }

    public function test_item_and_calculator_pages_have_no_empty_img_src_and_hero_priority(): void
    {
        $itemHtml = $this->get('http://www.sabex.lab/products/speed-hero')->assertOk()->getContent();
        $this->assertStringContainsString('fetchpriority="high"', $itemHtml);
        $this->assertStringNotContainsString('<img src=""', $itemHtml);

        $calcHtml = $this->get('http://www.sabex.lab/steal-a-brainrot-trading-calculator')->assertOk()->getContent();
        $this->assertStringNotContainsString('<img src=""', $calcHtml);
        $this->assertStringContainsString('data-selected-image', $calcHtml);
        $this->assertStringContainsString('width="48" height="48"', $calcHtml);
    }

    public function test_wiki_catalog_truncates_ssr_to_50_rows_and_reuses_svg_symbols(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            SeoItem::query()->create([
                'seo_game_id' => $this->game->id,
                'slug' => 'secret-bulk-'.$i,
                'name' => 'Secret Bulk '.$i,
                'rarity' => 'Secret',
                'is_listed' => true,
                'is_publish_html' => true,
                'image_url' => 'https://example.com/item-'.$i.'.png',
                'local_image_url' => '',
                'avg_coins_raw' => (string) (1000 + $i),
                'attributes_json' => [
                    'rot_rocks' => [
                        'base_income' => 1000 + $i,
                        'robux_value' => 100 + $i,
                        'demand' => 'HIGH',
                        'trend' => 'rising',
                    ],
                ],
                'sort_order' => 0,
            ]);
        }

        $this->artisan('seo:sab-wiki-catalog')->assertSuccessful();
        $this->assertFileExists(SabWikiCatalogService::path());

        $html = $this->get('http://www.sabex.lab/wiki/all-secret-brainrots')->assertOk()->getContent();

        $this->assertSame(50, substr_count($html, '<tr data-wiki-row'));
        $this->assertStringContainsString('data-wiki-load-more', $html);
        $this->assertStringContainsString('fetchpriority="high"', $html);
        $this->assertStringContainsString('<symbol id="sab-trend-up"', $html);
        $this->assertStringContainsString('<use href="#sab-trend-up"/>', $html);
        $this->assertStringContainsString('/static/css/sab-wiki.css?v=', $html);
        [$wikiHead] = explode('</head>', $html, 2);
        $this->assertStringContainsString('/static/css/sab-wiki.css?v=', $wikiHead);
    }

    public function test_calculator_inlines_manifest_preloads_bootstrap_and_pushes_styles_to_head(): void
    {
        $this->artisan('seo:sab-calculator-catalog')->assertSuccessful();
        $manifest = SabCalculatorCatalogService::readManifest();
        $this->assertIsArray($manifest);
        $this->assertNotEmpty($manifest['bootstrap'] ?? null);

        $html = $this->get('http://www.sabex.lab/steal-a-brainrot-trading-calculator')->assertOk()->getContent();
        [$head, $body] = explode('</head>', $html, 2);

        $this->assertStringContainsString('/static/css/sab-calculator-ui.css?v=', $head);
        $this->assertStringNotContainsString('/static/css/sab-calculator-ui.css?v=', $body);
        $this->assertStringContainsString('<link rel="preload" href="'.$manifest['bootstrap'].'" as="fetch" crossorigin />', $head);

        $this->assertSame(1, preg_match(
            '/<script type="application\/json" id="sab-trade-builder-config">(.*?)<\/script>/s',
            $html,
            $match,
        ));
        $config = json_decode($match[1], true);
        $this->assertIsArray($config);
        $this->assertNull($config['data'] ?? null);
        $this->assertSame('/data/calc/sab/manifest.json', $config['catalogManifestUrl'] ?? null);
        $this->assertSame($manifest['bootstrap'], data_get($config, 'catalogManifest.bootstrap'));
    }

    public function test_catalog_json_endpoints_negotiate_gzip_and_preserve_plain_json_fallback(): void
    {
        $this->artisan('seo:sab-calculator-catalog')->assertSuccessful();
        $this->artisan('seo:sab-wiki-catalog')->assertSuccessful();
        $this->artisan('seo:sab-exist-count-refresh')->assertSuccessful();

        $manifest = SabCalculatorCatalogService::readManifest();
        $this->assertIsArray($manifest);

        $endpoints = [
            'bootstrap.json' => 'http://www.sabex.lab'.(string) ($manifest['bootstrap'] ?? ''),
            'value-list.json' => 'http://www.sabex.lab'.(string) ($manifest['value_list'] ?? ''),
            'sab-wiki-catalog.json' => 'http://www.sabex.lab'.SabWikiCatalogService::publicUrl(),
            'sab-exist-count-list.json' => 'http://www.sabex.lab'.SabExistCountCatalogService::publicUrl(),
        ];

        foreach ($endpoints as $label => $url) {
            $gzipResponse = $this->withHeaders(['Accept-Encoding' => 'gzip'])->get($url);
            $gzipResponse->assertOk();
            $this->assertSame('gzip', $gzipResponse->headers->get('Content-Encoding'), "{$label} should return Content-Encoding: gzip");
            $this->assertStringContainsString('Accept-Encoding', (string) $gzipResponse->headers->get('Vary'), "{$label} should vary on Accept-Encoding");

            $compressedBytes = $this->extractResponseBytes($gzipResponse);
            $this->assertNotSame('', $compressedBytes, "{$label} gzip payload must not be empty");
            $decompressed = @gzdecode($compressedBytes);
            $this->assertIsString($decompressed, "{$label} gzip payload must be valid gzip stream");
            $decodedGzip = json_decode($decompressed, true);
            $this->assertIsArray($decodedGzip, "{$label} decoded gzip JSON must be valid");

            $plainResponse = $this->withHeaders(['Accept-Encoding' => ''])->get($url);
            $plainResponse->assertOk();
            $this->assertNull($plainResponse->headers->get('Content-Encoding'), "{$label} without Accept-Encoding should remain uncompressed");
            $this->assertStringContainsString('Accept-Encoding', (string) $plainResponse->headers->get('Vary'));

            $plainBytes = $this->extractResponseBytes($plainResponse);
            $decodedPlain = json_decode($plainBytes, true);
            $this->assertIsArray($decodedPlain, "{$label} plain JSON fallback must be valid");
            $this->assertSame($decodedPlain, $decodedGzip, "{$label} gzip and plain payloads must match");
        }
    }

    public function test_games_routes_avoid_full_seo_items_hydration_and_render_priority_cover_images(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            SeoItem::query()->create([
                'seo_game_id' => $this->game->id,
                'slug' => 'extra-game-item-'.$i,
                'name' => 'Extra Game Item '.$i,
                'rarity' => 'Common',
                'total_exists' => 1000 + $i,
                'is_listed' => true,
                'is_publish_html' => true,
                'image_url' => '',
                'local_image_url' => '',
                'avg_coins_raw' => '10',
                'sort_order' => 0,
            ]);
        }

        foreach (['/games', '/games/steal-a-brainrot-simulator'] as $path) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $response = $this->get('http://www.sabex.lab'.$path);
            $queries = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();

            $response->assertOk();
            $html = (string) $response->getContent();

            foreach ($queries as $sql) {
                $normalized = strtolower($sql);
                $this->assertDoesNotMatchRegularExpression(
                    '/select\s+\*\s+from\s+[`"]?seo_items[`"]?/i',
                    $normalized,
                    "{$path} must not execute full-table select * from seo_items",
                );
                $this->assertDoesNotMatchRegularExpression(
                    '/\bfrom\s+[`"]?seo_item_(?:variants|current_values|translations)[`"]?/i',
                    $normalized,
                    "{$path} must not eager-load full seo_item_variants/current_values/translations tables",
                );
            }

            $this->assertMatchesRegularExpression(
                '/<img\b(?=[^>]*\bwidth="480")(?=[^>]*\bheight="273")(?=[^>]*\bfetchpriority="high")[^>]*>/i',
                $html,
                "{$path} should render hero game cover as prioritized <img> with width and height",
            );
        }
    }

    public function test_wiki_multi_group_truncates_to_six_rows_while_single_rarity_keeps_fifty_and_rebirth_omits_wiki_js(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            SeoItem::query()->create([
                'seo_game_id' => $this->game->id,
                'slug' => 'common-bulk-'.$i,
                'name' => 'Common Bulk '.$i,
                'rarity' => 'Common',
                'is_listed' => true,
                'is_publish_html' => true,
                'image_url' => 'https://example.com/common-'.$i.'.png',
                'local_image_url' => '',
                'avg_coins_raw' => (string) (10 + $i),
                'sort_order' => 0,
            ]);
        }

        for ($i = 1; $i <= 55; $i++) {
            SeoItem::query()->create([
                'seo_game_id' => $this->game->id,
                'slug' => 'secret-group-'.$i,
                'name' => 'Secret Group '.$i,
                'rarity' => 'Secret',
                'is_listed' => true,
                'is_publish_html' => true,
                'image_url' => 'https://example.com/secret-'.$i.'.png',
                'local_image_url' => '',
                'avg_coins_raw' => (string) (500 + $i),
                'sort_order' => 0,
            ]);
        }

        $this->artisan('seo:sab-wiki-catalog')->assertSuccessful();

        $allHtml = (string) $this->get('http://www.sabex.lab/wiki/all-brainrots')->assertOk()->getContent();
        $this->assertGreaterThan(0, preg_match_all('/<section\b[^>]*\bdata-wiki-section\b[^>]*>(.*?)<\/section>/s', $allHtml, $sections));
        $this->assertCount(2, $sections[1]);
        foreach ($sections[1] as $sectionHtml) {
            $this->assertSame(6, substr_count($sectionHtml, '<tr data-wiki-row'));
        }
        $this->assertSame(12, substr_count($allHtml, '<tr data-wiki-row'));
        $this->assertStringContainsString('/static/js/sab-wiki.js?v=', $allHtml);

        $secretHtml = (string) $this->get('http://www.sabex.lab/wiki/all-secret-brainrots')->assertOk()->getContent();
        $this->assertSame(50, substr_count($secretHtml, '<tr data-wiki-row'));
        $this->assertStringContainsString('/static/js/sab-wiki.js?v=', $secretHtml);

        $rebirthHtml = (string) $this->get('http://www.sabex.lab/wiki/steal-a-brainrot-rebirth-list')->assertOk()->getContent();
        $this->assertStringNotContainsString('sab-wiki.js', $rebirthHtml);
    }

    public function test_long_news_article_renders_first_ten_h2_sections_and_defers_remaining_into_template(): void
    {
        $batches = [];
        for ($i = 1; $i <= 15; $i++) {
            $batches[] = sprintf(
                '<section data-sab-update-log-date="2026-08-%02d"><h2>Update Batch %d</h2><p>Details for batch %d.</p></section>',
                $i,
                $i,
                $i,
            );
        }

        SeoNewsArticle::query()->create([
            'seo_site_id' => $this->site->id,
            'type' => SeoNewsArticle::TYPE_NEWS,
            'slug' => 'oversize-update-log',
            'locale' => 'en',
            'title' => 'Oversize Update Log',
            'excerpt' => 'System update log batches.',
            'cover_image_url' => '/static/img/trades-default-avatar.webp',
            'body_html' => implode("\n", $batches),
            'status' => 'published',
            'published_at' => now()->subHour(),
            'is_system_log' => true,
        ]);

        $html = (string) $this->get('http://www.sabex.lab/news/oversize-update-log')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<img\b(?=[^>]*\bsrc="[^"]*trades-default-avatar\.webp")(?=[^>]*\bwidth="\d+")(?=[^>]*\bheight="\d+")(?=[^>]*\bfetchpriority="high")[^>]*>/i',
            $html,
        );

        $this->assertSame(1, preg_match('/<template\s+data-news-more-batches>(.*?)<\/template>/s', $html, $templateMatch));
        $deferredHtml = $templateMatch[1];
        $this->assertSame(5, preg_match_all('/<h2\b/i', $deferredHtml));
        $this->assertStringContainsString('Update Batch 11', $deferredHtml);
        $this->assertStringContainsString('Update Batch 15', $deferredHtml);

        $htmlWithoutTemplate = str_replace($templateMatch[0], '', $html);
        $this->assertSame(1, preg_match('/<div class="sab-news-body" data-news-body>(.*?)<\/div>/s', $htmlWithoutTemplate, $bodyMatch));
        $visibleBodyHtml = $bodyMatch[1];
        $this->assertSame(10, preg_match_all('/<h2\b/i', $visibleBodyHtml));
        $this->assertStringContainsString('Update Batch 10', $visibleBodyHtml);
        $this->assertStringNotContainsString('Update Batch 11', $visibleBodyHtml);
        $this->assertStringContainsString('data-news-load-more', $htmlWithoutTemplate);
    }

    public function test_list_pages_push_sab_lists_css_to_head_omit_page_body_styles_and_avoid_duplicate_inline_rows(): void
    {
        $this->artisan('seo:sab-exist-count-refresh')->assertSuccessful();
        $this->artisan('seo:sab-calculator-catalog')->assertSuccessful();
        $manifest = SabCalculatorCatalogService::readManifest();
        $this->assertIsArray($manifest);

        $pages = [
            '/' => SabExistCountCatalogService::publicUrl(),
            '/sab-exist-count-list' => SabExistCountCatalogService::publicUrl(),
            '/sab-value-list' => (string) ($manifest['value_list'] ?? ''),
        ];

        foreach ($pages as $path => $expectedDataUrl) {
            $html = (string) $this->get('http://www.sabex.lab'.$path)->assertOk()->getContent();
            [$head, $body] = explode('</head>', $html, 2);

            $this->assertStringContainsString('/static/css/sab-lists.css?v=', $head, "{$path} <head> must link sab-lists.css");

            preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $body, $styleBlocks);
            $pageSpecificStyles = array_values(array_filter(
                $styleBlocks[1],
                static fn (string $css): bool => ! str_contains($css, '.trades-auth-modal')
                    && ! str_contains($css, '.sab-wiki-shortcut-module'),
            ));
            $this->assertSame([], $pageSpecificStyles, "{$path} <body> must not contain inline list <style> blocks");

            $this->assertStringContainsString('var DATA_URL = '.json_encode($expectedDataUrl, JSON_UNESCAPED_SLASHES).';', $body);
            $this->assertStringContainsString('let ALL_ROWS = [];', $body, "{$path} must not duplicate SSR rows in inline JS when snapshot DATA_URL exists");
        }
    }

    public function test_google_adsense_script_and_preconnect_remain_intact_on_home_calculator_and_trading(): void
    {
        $routes = [
            '/',
            '/steal-a-brainrot-trading-calculator',
            '/trading',
        ];

        foreach ($routes as $path) {
            $html = (string) $this->get('http://www.sabex.lab'.$path)->assertOk()->getContent();
            $this->assertStringContainsString(
                'rel="preconnect" href="https://pagead2.googlesyndication.com"',
                $html,
                "{$path} must preserve AdSense preconnect",
            );
            $this->assertStringContainsString(
                'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-4457622474147266',
                $html,
                "{$path} must preserve AdSense script tag",
            );
        }
    }

    public function test_seasonal_christmas_header_decor_renders_and_supports_theme_toggle(): void
    {
        $xmasHtml = (string) $this->get('http://www.sabex.lab/?theme=christmas')->assertOk()->getContent();
        $this->assertStringContainsString('data-sab-christmas-decor', $xmasHtml);
        $this->assertStringContainsString('data-sab-christmas-snow', $xmasHtml);
        $this->assertStringContainsString('/static/img/christmas-bough.svg', $xmasHtml);
        $this->assertStringContainsString('sab-logo-xmas__hat', $xmasHtml);
        $this->assertStringContainsString('adsbygoogle.js?client=ca-pub-4457622474147266', $xmasHtml);

        $offHtml = (string) $this->get('http://www.sabex.lab/?theme=off')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-sab-christmas-decor', $offHtml);
        $this->assertStringNotContainsString('data-sab-christmas-snow', $offHtml);
        $this->assertStringNotContainsString('sab-logo-xmas__hat', $offHtml);

        $this->assertTrue(\App\Support\SabSeasonalTheme::isChristmas(null, \Illuminate\Support\Carbon::create(2026, 12, 26)));
        $this->assertTrue(\App\Support\SabSeasonalTheme::isChristmas(null, \Illuminate\Support\Carbon::create(2027, 1, 5)));
        $this->assertFalse(\App\Support\SabSeasonalTheme::isChristmas(null, \Illuminate\Support\Carbon::create(2027, 1, 6)));
    }

    public function test_mobile_inp_and_lcp_optimizations_are_present(): void
    {
        $chromeCss = (string) File::get(public_path('static/css/sab-chrome.css'));
        $this->assertMatchesRegularExpression('/@media\s*\(max-width:\s*767px\)\s*\{\s*\.sab-xmas-snow\s*\{\s*display:\s*none;/s', $chromeCss);

        $listsCss = (string) File::get(public_path('static/css/sab-lists.css'));
        $this->assertStringContainsString('content-visibility:auto', $listsCss);

        $homeHtml = (string) $this->get('http://www.sabex.lab/')->assertOk()->getContent();
        $this->assertStringContainsString('window.__sabGtagLoaded', $homeHtml);
        $this->assertStringContainsString("document.addEventListener('DOMContentLoaded', scheduleGtag, { once: true })", $homeHtml);
        $this->assertStringContainsString('{ timeout: 1500 }', $homeHtml);
        $this->assertStringContainsString('fetchpriority="low"', $homeHtml);
        $this->assertStringContainsString("tbody.insertAdjacentHTML('beforeend'", $homeHtml);
        $this->assertStringContainsString('yieldToPaint', $homeHtml);
        $this->assertStringContainsString('adsbygoogle.js?client=ca-pub-4457622474147266', $homeHtml);

        $vlHtml = (string) $this->get('http://www.sabex.lab/sab-value-list')->assertOk()->getContent();
        $this->assertStringContainsString("grid.insertAdjacentHTML('beforeend'", $vlHtml);
        $this->assertStringContainsString('yieldToPaint', $vlHtml);

        $sitemapSrc = (string) File::get(app_path('Services/Seo/SabSitemapBuilder.php'));
        $this->assertStringContainsString("config('sab.sitemap_cache_ttl', 14400)", $sitemapSrc);

        $builderJs = (string) File::get(public_path('static/js/sab-trade-builder.js'));
        $this->assertStringContainsString('traitsDirty', $builderJs);
        $this->assertStringContainsString("state.configTab === 'traits'", $builderJs);
        $this->assertStringContainsString('function yieldToPaint(', $builderJs);
        $this->assertStringContainsString('appendFrom', $builderJs);
        $this->assertStringContainsString('data-brainrot-id', $builderJs);
        $this->assertStringContainsString('data-trait-id', $builderJs);
        $this->assertStringNotContainsString('text.innerHTML =', $builderJs);

        $this->assertMatchesRegularExpression('/toggle\?\.addEventListener\(\'click\',\s*\(\)\s*=>\s*\{\s*yieldToPaint\(/s', $homeHtml);
    }

    private function extractResponseBytes(TestResponse $response): string
    {
        if ($response->baseResponse instanceof BinaryFileResponse) {
            return (string) File::get($response->baseResponse->getFile()->getPathname());
        }

        return (string) $response->getContent();
    }
}

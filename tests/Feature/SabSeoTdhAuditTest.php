<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoNewsArticle;
use App\Models\SeoSite;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabSitemapBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\Concerns\CreatesTradeTables;
use Tests\TestCase;

class SabSeoTdhAuditTest extends TestCase
{
    use CreatesSabWikiTables;
    use CreatesTradeTables;
    use RefreshDatabase;

    public function test_default_social_images_exist_and_adsense_remains_intact(): void
    {
        $ogPath = public_path('static/img/og-image.png');
        $twPath = public_path('static/img/twitter-image.png');
        $this->assertFileExists($ogPath);
        $this->assertFileExists($twPath);

        $size = getimagesize($ogPath);
        $this->assertIsArray($size);
        $this->assertSame(1200, $size[0]);
        $this->assertSame(630, $size[1]);

        $head = file_get_contents(resource_path('views/seo/sab/partials/_head.blade.php'));
        $calcHead = file_get_contents(resource_path('views/seo/sab/partials/_head-calculator.blade.php'));
        $this->assertStringContainsString('adsbygoogle.js?client=ca-pub-4457622474147266', (string) $head);
        $this->assertStringContainsString('https://sabexistcount.com/static/img/og-image.png', (string) $head);
        $this->assertStringNotContainsString('/uploads/images/sab/og-image.png', (string) $head);
        $this->assertStringContainsString('adsbygoogle.js?client=ca-pub-4457622474147266', (string) $calcHead);
    }

    public function test_static_page_body_strips_leading_duplicate_h1_and_demotes_others(): void
    {
        $service = app(SabRenderService::class);
        $method = new ReflectionMethod($service, 'staticPageBodyForDisplay');

        $article = new SeoNewsArticle([
            'title' => 'Privacy Policy',
            'body_html' => '<div><header><h1>Privacy Policy</h1></header><p>Body text</p><h1>Section</h1></div>',
        ]);

        [$heading, $body] = $method->invoke($service, $article);
        $this->assertSame('Privacy Policy', $heading);
        $this->assertStringNotContainsString('<h1', $body);
        $this->assertStringNotContainsString('<header>', $body);
        $this->assertStringContainsString('<h2>Section</h2>', $body);
    }

    public function test_resolve_news_seo_title_prevents_double_brand_and_caps_length(): void
    {
        $service = app(SabRenderService::class);
        $method = new ReflectionMethod($service, 'resolveNewsSeoTitle');

        $withBrand = new SeoNewsArticle([
            'title' => 'June 2026 Exist Count List | SABExistCount',
            'meta_title' => '',
        ]);
        $t1 = $method->invoke($service, $withBrand);
        $this->assertSame('June 2026 Exist Count List | SABExistCount', $t1);

        $longTitle = new SeoNewsArticle([
            'title' => 'Steal a Brainrot SAB Values Market Watch: Headless Horseman Rebounds, Dragon Cannelloni Drops – August 19, 2026',
            'meta_title' => '',
        ]);
        $t2 = $method->invoke($service, $longTitle);
        $this->assertLessThanOrEqual(68, mb_strlen($t2));
        $this->assertStringEndsWith('…', $t2);
    }

    public function test_item_default_seo_title_shortens_brand_suffix_for_long_names(): void
    {
        $service = app(SabRenderService::class);
        $method = new ReflectionMethod($service, 'itemDefaultSeoTitle');

        $item = new SeoItem(['rarity' => 'Secret']);
        $short = $method->invoke($service, $item, 'Krampus');
        $long = $method->invoke($service, $item, 'Garama and Madundung Very Long Variant');

        $this->assertStringEndsWith('| Steal a Brainrot', $short);
        $this->assertStringNotContainsString('2026', $short);
        $this->assertStringEndsWith('| SAB', $long);

        $garama = new SeoItem([
            'rarity' => 'Secret',
            'attributes_json' => [
                'rot_rocks' => ['robux_value' => 15000],
                'verified_stats' => ['base_income' => '$50M/s', 'base_cost' => '$10B'],
            ],
        ]);
        $garamaTitle = $method->invoke($service, $garama, 'Garama and Madundung');
        $this->assertLessThanOrEqual(60, mb_strlen($garamaTitle));
        $this->assertStringEndsWith('| SAB', $garamaTitle);
    }

    public function test_sitemap_omits_empty_profiles_shard(): void
    {
        $this->createTradeTables();
        $builder = app(SabSitemapBuilder::class);
        SabSitemapBuilder::forgetCache();

        $xml = $builder->indexXml();
        $this->assertStringNotContainsString('/sitemaps/profiles-1.xml', $xml);
    }

    public function test_games_hub_and_pt_hreflang_helpers_are_localized(): void
    {
        $this->assertSame('pt-BR', SabRenderService::localeHreflang('pt'));
        $this->assertSame('es', SabRenderService::localeHreflang('es'));

        $method = new ReflectionMethod(SabRenderService::class, 'gamesHubSeoCopy');
        $en = $method->invoke(null, 'en');
        $pt = $method->invoke(null, 'pt');
        $de = $method->invoke(null, 'de');

        $this->assertNotSame($en['title'], $pt['title']);
        $this->assertNotSame($en['description'], $de['description']);
        $this->assertNotSame($en['h1'], $pt['h1']);
        $this->assertLessThanOrEqual(68, mb_strlen($pt['title']));
        $this->assertLessThanOrEqual(160, mb_strlen($de['description']));
    }

    public function test_news_upsert_command_publishes_sab2_article_with_faq_jsonld_and_internal_links(): void
    {
        config(['sab.hosts.www' => 'www.sabex.lab']);
        $this->createSeoTables();
        $this->createTradeTables();

        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB Exist Count',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => [],
        ]);
        SeoGame::query()->create([
            'seo_site_id' => $site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);

        $jsonRelPath = 'resources/seo/sab/news/sab2-announcement-2026-12-30.json';
        $this->assertFileExists(base_path($jsonRelPath));

        $this->artisan('seo:sab-news-upsert', [
            'path' => $jsonRelPath,
            '--skip-wiki-catalog' => true,
        ])->assertSuccessful();

        $slug = 'steal-a-brainrot-2-release-date-summer-2027-update-no-wipe';
        $article = SeoNewsArticle::query()->where('slug', $slug)->first();
        $this->assertNotNull($article);
        $this->assertLessThanOrEqual(60, mb_strlen((string) $article->meta_title));
        $this->assertGreaterThanOrEqual(140, mb_strlen((string) $article->meta_description));
        $this->assertLessThanOrEqual(160, mb_strlen((string) $article->meta_description));
        $this->assertStringNotContainsString('—', (string) $article->title);
        $this->assertStringNotContainsString('—', (string) $article->meta_description);
        $this->assertStringNotContainsString('—', (string) $article->body_html);

        $this->assertFileExists(public_path('static/img/sab-news/'.$slug.'.webp'));
        $this->assertFileExists(public_path('static/img/sab-news/steal-a-brainrot-2-dobigleaks-sammy-announcement-x-post.webp'));
        $this->assertFileExists(public_path('static/img/sab-news/steal-a-brainrot-2-summer-2027-mm2-model-vs-lookalikes.webp'));

        $html = (string) $this->get('http://www.sabex.lab/news/'.$slug)->assertOk()->getContent();
        $this->assertStringContainsString(
            '<title>Steal a Brainrot 2 Release Date: Summer 2027 Update, No Wipe</title>',
            $html,
        );
        $this->assertStringContainsString(
            'content="https://sabexistcount.com/static/img/sab-news/'.$slug.'.webp"',
            $html,
        );
        $this->assertStringNotContainsString('bloxb', strtolower($html));
        $this->assertStringNotContainsString('starpets', strtolower($html));
        $this->assertStringNotContainsString('eldorado', strtolower($html));

        foreach ([
            '/sab-exist-count-list',
            '/sab-value-list',
            '/steal-a-brainrot-trading-calculator',
            '/value-changes',
            '/trading',
            '/wiki/admin-abuse',
            '/wiki/all-og-brainrots',
            '/wiki/all-secret-brainrots',
            '/wiki/steal-a-brainrot-rebirth-list',
            '/wiki/rituals',
            '/products/strawberry-elephant',
            '/products/meowl',
            '/products/dragon-frostini',
            '/products/dragon-cannelloni',
            '/products/la-yummy-combinasion',
        ] as $expectedInternalHref) {
            $this->assertStringContainsString('href="'.$expectedInternalHref.'"', $html);
        }

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $ldMatches);
        $this->assertNotEmpty($ldMatches[1]);

        $foundNewsArticle = false;
        $foundBreadcrumb = false;
        $faqQuestions = [];

        foreach ($ldMatches[1] as $rawJson) {
            $decoded = json_decode($rawJson, true);
            $this->assertIsArray($decoded, 'Invalid JSON-LD block rendered on news page.');
            foreach ($decoded['@graph'] ?? [$decoded] as $node) {
                $type = $node['@type'] ?? '';
                if ($type === 'NewsArticle') {
                    $foundNewsArticle = true;
                    $this->assertSame($article->title, $node['headline'] ?? '');
                } elseif ($type === 'BreadcrumbList') {
                    $foundBreadcrumb = true;
                } elseif ($type === 'FAQPage') {
                    foreach ($node['mainEntity'] ?? [] as $qNode) {
                        $faqQuestions[] = (string) ($qNode['name'] ?? '');
                    }
                }
            }
        }

        $this->assertTrue($foundNewsArticle, 'NewsArticle JSON-LD node must be present.');
        $this->assertTrue($foundBreadcrumb, 'BreadcrumbList JSON-LD node must be present.');
        $this->assertCount(6, $faqQuestions, 'FAQPage JSON-LD node must extract all 6 FAQ questions.');
        $this->assertContains('When is Steal a Brainrot 2 coming out?', $faqQuestions);
    }

    public function test_internal_news_sync_endpoint_enforces_token_and_upserts_sanitized_article(): void
    {
        config(['sab.hosts.www' => 'www.sabex.lab']);
        $this->createSeoTables();
        $this->createTradeTables();

        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB Exist Count',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => [],
        ]);
        SeoGame::query()->create([
            'seo_site_id' => $site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);

        $payload = [
            'slug' => 'test-internal-sync-news',
            'locale' => 'en',
            'status' => 'published',
            'sort_order' => 88,
            'title' => 'Test Internal Sync News',
            'meta_title' => 'Test Internal Sync News',
            'meta_description' => 'Test internal sync description.',
            'cover_image_url' => '/static/img/sab-news/steal-a-brainrot-2-release-date-summer-2027-update-no-wipe.webp',
            'body_html' => '<p>Safe text</p><script>alert(1)</script>',
        ];

        config(['sab.admin_abuse_sync_token' => '']);
        $this->postJson('http://www.sabex.lab/api/internal/news/sync', $payload)
            ->assertStatus(503);

        config(['sab.admin_abuse_sync_token' => 'secret-sync-token-123']);
        $this->postJson('http://www.sabex.lab/api/internal/news/sync', $payload)
            ->assertStatus(401);

        $this->withToken('wrong-token')
            ->postJson('http://www.sabex.lab/api/internal/news/sync', $payload)
            ->assertStatus(401);

        $this->withToken('secret-sync-token-123')
            ->postJson('http://www.sabex.lab/api/internal/news/sync', array_merge($payload, [
                'cover_image_url' => 'javascript:alert(1)',
            ]))
            ->assertStatus(422);

        $this->withToken('secret-sync-token-123')
            ->postJson('http://www.sabex.lab/api/internal/news/sync', $payload)
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'slug' => 'test-internal-sync-news',
                'status' => 'published',
                'sort_order' => 88,
            ]);

        $saved = SeoNewsArticle::query()->where('slug', 'test-internal-sync-news')->first();
        $this->assertNotNull($saved);
        $this->assertStringContainsString('<p>Safe text</p>', (string) $saved->body_html);
        $this->assertStringNotContainsString('<script', (string) $saved->body_html);
    }

    public function test_january_2027_rollover_wiki_redirects_and_news_articles(): void
    {
        config(['sab.hosts.www' => 'www.sabex.lab']);
        $this->createSeoTables();
        $this->createTradeTables();

        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB Exist Count',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => [],
        ]);
        SeoGame::query()->create([
            'seo_site_id' => $site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);

        $this->get('http://www.sabex.lab/wiki/lucky-blocks')
            ->assertStatus(301)
            ->assertRedirect('http://www.sabex.lab/wiki/all-lucky-blocks');
        $this->get('http://www.sabex.lab/wiki/fusions')
            ->assertStatus(301)
            ->assertRedirect('http://www.sabex.lab/wiki/all-fusions');

        $codesHtml = (string) $this->get('http://www.sabex.lab/steal-a-brainrot-codes')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<title>Steal a Brainrot Codes \(January 2027\)/', $codesHtml);

        $rebirthHtml = (string) $this->get('http://www.sabex.lab/wiki/steal-a-brainrot-rebirth-list')->assertOk()->getContent();
        $this->assertStringContainsString('(Jan 2027)</title>', $rebirthHtml);

        $traitsHtml = (string) $this->get('http://www.sabex.lab/wiki/traits')->assertOk()->getContent();
        $this->assertStringNotContainsString('Traits List (2026)', $traitsHtml);
        $this->assertMatchesRegularExpression('/<title>Steal a Brainrot Traits List \([A-Z][a-z]{2} 20\d{2}\)/', $traitsHtml);

        $newsFiles = [
            'resources/seo/sab/news/sab-values-market-watch-january-2027.json' => 'steal-a-brainrot-sab-values-market-watch-january-2027-top-secrets-christmas-limiteds',
            'resources/seo/sab/news/january-2027-admin-abuse-codes-schedule.json' => 'steal-a-brainrot-january-2027-admin-abuse-schedule-codes-post-christmas-guide',
        ];

        foreach ($newsFiles as $relPath => $slug) {
            $this->assertFileExists(base_path($relPath));
            $this->artisan('seo:sab-news-upsert', [
                'path' => $relPath,
                '--skip-wiki-catalog' => true,
            ])->assertSuccessful();

            $article = SeoNewsArticle::query()->where('slug', $slug)->first();
            $this->assertNotNull($article);
            $this->assertLessThanOrEqual(60, mb_strlen((string) $article->meta_title));
            $this->assertGreaterThanOrEqual(140, mb_strlen((string) $article->meta_description));
            $this->assertLessThanOrEqual(160, mb_strlen((string) $article->meta_description));
            $this->assertStringNotContainsString('—', (string) $article->title);
            $this->assertStringNotContainsString('—', (string) $article->meta_description);
            $this->assertStringNotContainsString('—', (string) $article->body_html);

            $coverPath = public_path('static/img/sab-news/'.$slug.'.webp');
            $this->assertFileExists($coverPath);
            $imgSize = getimagesize($coverPath);
            $this->assertIsArray($imgSize);
            $this->assertSame(1200, $imgSize[0]);
            $this->assertSame(675, $imgSize[1]);

            $html = (string) $this->get('http://www.sabex.lab/news/'.$slug)->assertOk()->getContent();
            $this->assertStringNotContainsString('bloxb', strtolower($html));
            $this->assertStringNotContainsString('starpets', strtolower($html));
            $this->assertStringNotContainsString('eldorado', strtolower($html));
            $this->assertStringContainsString('href="/sab-value-list"', $html);
            $this->assertStringContainsString('href="/steal-a-brainrot-trading-calculator"', $html);

            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $ldMatches);
            $foundNews = false;
            $foundCrumb = false;
            $faqCount = 0;
            foreach ($ldMatches[1] as $rawJson) {
                $decoded = json_decode($rawJson, true);
                $this->assertIsArray($decoded);
                foreach ($decoded['@graph'] ?? [$decoded] as $node) {
                    if (($node['@type'] ?? '') === 'NewsArticle') {
                        $foundNews = true;
                    } elseif (($node['@type'] ?? '') === 'BreadcrumbList') {
                        $foundCrumb = true;
                    } elseif (($node['@type'] ?? '') === 'FAQPage') {
                        $faqCount += count($node['mainEntity'] ?? []);
                    }
                }
            }
            $this->assertTrue($foundNews, "NewsArticle JSON-LD missing for {$slug}");
            $this->assertTrue($foundCrumb, "BreadcrumbList JSON-LD missing for {$slug}");
            $this->assertSame(6, $faqCount, "Expected 6 FAQ questions for {$slug}");
        }
    }

    public function test_value_list_exposes_income_exist_sorting_and_wiki_tier_list_renders_dual_rankings(): void
    {
        config(['sab.hosts.www' => 'www.sabex.lab']);
        $this->createSeoTables();
        $this->createTradeTables();

        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB Exist Count',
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

        SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'headless-horseman',
            'name' => 'Headless Horseman',
            'rarity' => 'OG',
            'is_listed' => true,
            'is_publish_html' => true,
            'total_exists' => 540,
            'attributes_json' => [
                'rot_rocks' => [
                    'robux_value' => 499998,
                    'base_income' => 550000000,
                    'base_cost' => 550000000000,
                    'demand' => 'AMAZING',
                    'trend' => 'RISING',
                ],
            ],
        ]);

        $vlHtml = (string) $this->get('http://www.sabex.lab/sab-value-list')->assertOk()->getContent();
        $this->assertStringContainsString('value="income_desc"', $vlHtml);
        $this->assertStringContainsString('value="exist_asc"', $vlHtml);
        $this->assertStringContainsString('$550M/s', $vlHtml);
        $this->assertStringContainsString('540', $vlHtml);

        $esVlHtml = (string) $this->get('http://www.sabex.lab/es/sab-value-list')->assertOk()->getContent();
        $this->assertStringContainsString('Ingresos ($/s) ↓', $esVlHtml);
        $this->assertStringContainsString('Existencias', $esVlHtml);

        $this->get('http://www.sabex.lab/steal-a-brainrot-tier-list')
            ->assertStatus(301)
            ->assertRedirect('http://www.sabex.lab/wiki/tier-list');
        $this->get('http://www.sabex.lab/sab-tier-list')
            ->assertStatus(301)
            ->assertRedirect('http://www.sabex.lab/wiki/tier-list');

        $tierHtml = (string) $this->get('http://www.sabex.lab/wiki/tier-list')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<title>(.*?)<\/title>/s', $tierHtml, $tm));
        $tierTitle = html_entity_decode($tm[1], ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString('Steal a Brainrot Tier List', $tierTitle);
        $this->assertLessThanOrEqual(60, mb_strlen($tierTitle));
        $this->assertStringContainsString('id="trading-value-tier-list"', $tierHtml);
        $this->assertStringContainsString('id="base-income-tier-list"', $tierHtml);
        $this->assertStringContainsString('Headless Horseman', $tierHtml);
        $this->assertStringContainsString('499,998 ROBUX', $tierHtml);
        $this->assertStringContainsString('$550M/s', $tierHtml);

        $wikiHubHtml = (string) $this->get('http://www.sabex.lab/wiki')->assertOk()->getContent();
        $this->assertStringContainsString('href="/wiki/tier-list"', $wikiHubHtml);

        $sitemapXml = (string) $this->get('http://www.sabex.lab/sitemaps/main.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>https://sabexistcount.com/wiki/tier-list</loc>', $sitemapXml);
    }
}

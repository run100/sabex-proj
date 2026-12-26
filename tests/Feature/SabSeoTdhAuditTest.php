<?php

namespace Tests\Feature;

use App\Models\SeoItem;
use App\Models\SeoNewsArticle;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabSitemapBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\Concerns\CreatesTradeTables;
use Tests\TestCase;

class SabSeoTdhAuditTest extends TestCase
{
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
        $this->assertStringEndsWith('| SAB', $long);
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
}

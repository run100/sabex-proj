<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoSite;
use App\Models\SeoUser;
use App\Models\TradeAuthAccount;
use App\Models\TradeUser;
use App\Services\Seo\HtmlSanitizerService;
use App\Services\Seo\SabRenderService;
use App\Services\Trades\EmailVerificationService;
use App\Services\Trades\TradeAuthAccountService;
use App\Support\AccessLogService;
use App\Support\SabHost;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\Concerns\CreatesTradeTables;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use CreatesSabWikiTables;
    use CreatesTradeTables;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        config([
            'app.key' => config('app.key') ?: 'base64:'.base64_encode(str_repeat('a', 32)),
            'app.url' => 'http://www.sabex.lab',
            'sab.hosts.www' => 'www.sabex.lab',
            'sab.hosts.admin' => 'x.sabex.lab',
            'sab.admin_allow_ips' => ['127.0.0.1', '::1'],
            'sab.trusted_proxies' => ['127.0.0.1', '::1'],
            'sab.trust_cf_connecting_ip' => false,
            'sab-trades.allow_email_login' => true,
            'sab-trades.allow_email_bind' => false,
        ]);

        $this->createSeoTables();
        $this->createTradeTables();

        SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => [],
        ]);
        SeoGame::query()->create([
            'seo_site_id' => 1,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);
        SeoItem::query()->create([
            'seo_game_id' => 1,
            'slug' => 'noobini',
            'name' => 'Noobini',
            'rarity' => 'Common',
            'description' => '',
            'summary' => '',
            'is_publish_html' => true,
            'is_listed' => true,
            'image_url' => '',
            'local_image_url' => '',
            'avg_coins_raw' => '10',
            'attributes_json' => [
                'rot_rocks' => [
                    'name' => 'Noobini',
                    'base_income' => 10,
                    'robux_value' => 10,
                    'demand' => 'HIGH',
                ],
            ],
            'sort_order' => 0,
        ]);
    }

    public function test_route_deduplication_signed_verify_origin_admin_isolation_and_route_cache(): void
    {
        $matchingNamedRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(static fn ($route): bool => $route->getName() === 'trades.email.verify')
            ->values();

        $this->assertCount(1, $matchingNamedRoutes);
        $this->assertNull($matchingNamedRoutes[0]->getDomain());

        $user = TradeUser::query()->create([
            'username' => 'verify_user',
            'display_name' => 'verify_user',
            'email' => 'verify@example.com',
            'email_verified_at' => null,
            'avatar_url' => '',
            'account_status' => TradeUser::STATUS_ACTIVE,
            'password' => 'password1',
            'roblox_sub' => null,
        ]);
        app(TradeAuthAccountService::class)->attachIdentity(
            $user,
            TradeAuthAccount::PROVIDER_EMAIL,
            'verify@example.com',
            ['username' => 'verify_user', 'email' => 'verify@example.com']
        );

        $this->get('http://127.0.0.1/')->assertOk();
        $this->get('http://localhost/')->assertOk();

        $signedUrl = app(EmailVerificationService::class)->signedUrl($user, 'verify@example.com');
        $this->assertStringStartsWith('http://www.sabex.lab/auth/email/verify/'.$user->id.'/', $signedUrl);
        $this->assertStringNotContainsString('127.0.0.1', $signedUrl);

        $this->get($signedUrl)->assertRedirect('/trading');
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->post('http://x.sabex.lab/auth/local/register', [
            'username' => 'blocked_on_admin',
            'password' => 'password1',
        ])->assertNotFound();
        $this->assertFalse(TradeUser::query()->where('username', 'blocked_on_admin')->exists());

        $this->get('http://x.sabex.lab/api/non-existent-endpoint')->assertNotFound();

        $patterns = SabHost::trustedHosts();
        foreach (['www.sabex.lab', 'x.sabex.lab', 'sabexistcount.com', 'www.sabexistcount.com', 'localhost', '127.0.0.1'] as $validHost) {
            $matched = collect($patterns)->contains(
                static fn (string $pattern): bool => preg_match('{'.$pattern.'}i', $validHost) === 1
            );
            $this->assertTrue($matched, "Expected trusted host pattern to match {$validHost}");
        }
        foreach (['wwwXsabexYlab', 'sabexistcountXcom', 'evil-sabexistcount.com'] as $spoofedHost) {
            $matched = collect($patterns)->contains(
                static fn (string $pattern): bool => preg_match('{'.$pattern.'}i', $spoofedHost) === 1
            );
            $this->assertFalse($matched, "Expected trusted host pattern to reject {$spoofedHost}");
        }

        $cachedRoutesPath = $this->app->getCachedRoutesPath();
        try {
            $exitCode = Artisan::call('route:cache');
            $this->assertSame(0, $exitCode);
            $this->assertFileExists($cachedRoutesPath);
        } finally {
            Artisan::call('route:clear');
        }
        $this->assertFileDoesNotExist($cachedRoutesPath);
    }

    public function test_spoofed_cf_connecting_ip_and_forwarded_headers_cannot_bypass_admin_ip_allowlist(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->withHeaders([
                'CF-Connecting-IP' => '127.0.0.1',
                'X-Forwarded-For' => '127.0.0.1',
            ])
            ->get('http://x.sabex.lab/login')
            ->assertForbidden();

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders([
                'CF-Connecting-IP' => '127.0.0.1',
                'X-Forwarded-For' => '203.0.113.99',
            ])
            ->get('http://x.sabex.lab/login')
            ->assertForbidden();

        config([
            'sab.trust_cf_connecting_ip' => true,
            'sab.trusted_proxies' => ['127.0.0.1'],
            'sab.admin_allow_ips' => ['10.20.30.0/24'],
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders([
                'CF-Connecting-IP' => '10.20.30.42',
                'X-Forwarded-For' => '198.51.100.5',
            ])
            ->get('http://x.sabex.lab/login')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders([
                'CF-Connecting-IP' => '10.20.31.1',
            ])
            ->get('http://x.sabex.lab/login')
            ->assertForbidden();

        $dirtyAgentRequest = Request::create('http://www.sabex.lab/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.5',
            'HTTP_USER_AGENT' => "Mozilla/5.0\r\nX-Injected: 1\x00\x7F".str_repeat('A', 520),
        ]);
        $cleanedUa = AccessLogService::userAgent($dirtyAgentRequest);
        $this->assertNotNull($cleanedUa);
        $this->assertSame(500, mb_strlen($cleanedUa));
        $this->assertSame(0, preg_match('/[\x00-\x1F\x7F]/', $cleanedUa));
    }

    public function test_security_headers_protect_responses_without_restricting_adsense_or_game_iframes(): void
    {
        $publicResponse = $this->get('http://www.sabex.lab/');
        $publicResponse->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        $this->assertFalse($publicResponse->headers->has('Content-Security-Policy'));
        $this->assertFalse($publicResponse->headers->has('Cross-Origin-Embedder-Policy'));
        $this->assertFalse($publicResponse->headers->has('Strict-Transport-Security'));

        $permissionsPolicy = (string) $publicResponse->headers->get('Permissions-Policy');
        foreach (['autoplay', 'fullscreen', 'browsing-topics', 'attribution-reporting', 'join-ad-interest-group', 'run-ad-auction'] as $preservedFeature) {
            $this->assertStringNotContainsString($preservedFeature, $permissionsPolicy);
        }

        $adminResponse = $this->get('http://x.sabex.lab/login');
        $adminResponse->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $previousEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $httpsProd = $this->get('https://www.sabex.lab/trading');
            $httpsProd->assertOk()
                ->assertHeader('Strict-Transport-Security', 'max-age=31536000');

            $httpProd = $this->get('http://www.sabex.lab/trading');
            $httpProd->assertOk();
            $this->assertFalse($httpProd->headers->has('Strict-Transport-Security'));
        } finally {
            $this->app['env'] = $previousEnv;
        }
    }

    public function test_rate_limiters_enforce_thresholds_and_trade_api_error_contract(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->post('http://x.sabex.lab/login', [
                    'email' => 'brute@sabex.lab',
                    'password' => 'wrong',
                ])
                ->assertNotFound();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post('http://x.sabex.lab/login', [
                'email' => 'brute@sabex.lab',
                'password' => 'wrong',
            ])
            ->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post('http://x.sabex.lab/login', [
                'email' => 'other@sabex.lab',
                'password' => 'wrong',
            ])
            ->assertNotFound();

        $admin = SeoUser::factory()->create();
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($admin, 'admin')
                ->postJson('http://x.sabex.lab/api/news/images', [])
                ->assertStatus(422);
        }
        $this->actingAs($admin, 'admin')
            ->postJson('http://x.sabex.lab/api/news/images', [])
            ->assertStatus(429);

        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.88'])
                ->post('http://www.sabex.lab/auth/local/login', [
                    'username' => 'nobody',
                    'password' => 'wrongpass',
                ])
                ->assertStatus(302);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.88'])
            ->post('http://www.sabex.lab/auth/local/login', [
                'username' => 'nobody',
                'password' => 'wrongpass',
            ])
            ->assertStatus(429);

        for ($i = 0; $i < 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.89'])
                ->getJson('http://www.sabex.lab/api/v1/brainrots/search?q=noob')
                ->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.89'])
            ->getJson('http://www.sabex.lab/api/v1/brainrots/search?q=noob')
            ->assertStatus(429)
            ->assertExactJson([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 'RATE_LIMITED',
                    'message' => 'Too many requests.',
                ],
            ]);

        $trader = TradeUser::query()->create([
            'roblox_sub' => '99100',
            'roblox_user_id' => 99100,
            'username' => 'ratetrader',
            'display_name' => 'RateTrader',
            'avatar_url' => '',
            'account_status' => TradeUser::STATUS_ACTIVE,
        ]);
        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($trader, 'trades')
                ->withServerVariables(['REMOTE_ADDR' => '198.51.100.90'])
                ->postJson('http://www.sabex.lab/api/v1/notifications/read-all')
                ->assertOk();
        }
        $this->actingAs($trader, 'trades')
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.90'])
            ->postJson('http://www.sabex.lab/api/v1/notifications/read-all')
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_news_upload_ignores_client_extension_and_validates_cover_image_url(): void
    {
        $admin = SeoUser::factory()->create();

        $realPng = UploadedFile::fake()->image('genuine.png', 16, 16);
        $phpTempPath = tempnam(sys_get_temp_dir(), 'sab_php_');
        $mismatchTempPath = tempnam(sys_get_temp_dir(), 'sab_img_');
        $this->assertNotFalse($phpTempPath);
        $this->assertNotFalse($mismatchTempPath);

        $pngBytes = (string) file_get_contents($realPng->getRealPath());
        file_put_contents($phpTempPath, $pngBytes);
        file_put_contents($mismatchTempPath, $pngBytes);

        $disguisedAsPhp = new UploadedFile(
            $phpTempPath,
            'backdoor.php',
            'image/png',
            null,
            true
        );
        $pngNamedAsJpg = new UploadedFile(
            $mismatchTempPath,
            'spoofed-client-ext.jpg',
            'image/jpeg',
            null,
            true
        );

        $savedPath = null;
        try {
            $this->actingAs($admin, 'admin')
                ->post('http://x.sabex.lab/api/news/images', [
                    'file' => $disguisedAsPhp,
                    'seo_site_id' => 1,
                ], ['Accept' => 'application/json'])
                ->assertStatus(422);

            $uploadResponse = $this->actingAs($admin, 'admin')
                ->post('http://x.sabex.lab/api/news/images', [
                    'file' => $pngNamedAsJpg,
                    'seo_site_id' => 1,
                ], ['Accept' => 'application/json'])
                ->assertCreated();

            $filename = (string) $uploadResponse->json('filename');
            $this->assertStringEndsWith('.png', $filename);
            $this->assertStringNotContainsString('.jpg', strtolower($filename));
            $this->assertStringNotContainsString('.php', strtolower($filename));
            $savedPath = public_path('uploads/images/sab/news/'.$filename);
            $this->assertFileExists($savedPath);
        } finally {
            if ($savedPath !== null && is_file($savedPath)) {
                File::delete($savedPath);
            }
            if (is_file($phpTempPath)) {
                @unlink($phpTempPath);
            }
            if (is_file($mismatchTempPath)) {
                @unlink($mismatchTempPath);
            }
        }

        $invalidImage = UploadedFile::fake()->createWithContent('fake.jpg', '<?php system($_GET["c"]); ?>');
        $this->actingAs($admin, 'admin')
            ->post('http://x.sabex.lab/api/news/images', [
                'file' => $invalidImage,
                'seo_site_id' => 1,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        foreach (['//evil.com/cover.png', 'javascript:alert(1)', 'http://evil.com/cover.png'] as $badCover) {
            $this->actingAs($admin, 'admin')
                ->postJson('http://x.sabex.lab/api/news', [
                    'seo_site_id' => 1,
                    'locale' => 'en',
                    'title' => 'Bad Cover '.md5($badCover),
                    'cover_image_url' => $badCover,
                    'status' => 'draft',
                ])
                ->assertStatus(422);
        }

        $this->actingAs($admin, 'admin')
            ->postJson('http://x.sabex.lab/api/news', [
                'seo_site_id' => 1,
                'locale' => 'en',
                'title' => 'Valid HTTPS Cover',
                'cover_image_url' => 'https://sabexistcount.com/static/img/og-image.png',
                'status' => 'draft',
            ])
            ->assertCreated();
    }

    public function test_html_sanitizer_enforces_system_log_dom_whitelist_and_blocks_protocol_relative_urls(): void
    {
        $sanitizer = app(HtmlSanitizerService::class);

        $dirtySystemLog = <<<'HTML'
<section id="log-2026-09-04" class="update-batch" data-sab-update-log-date="2026-09-04" onclick="alert(1)">
    <h4>Update Summary</h4>
    <div class="meta"><time datetime="2026-09-04">Sep 4, 2026</time><span>Live</span></div>
    <dl><dt>Krampus</dt><dd>Added</dd></dl>
    <hr>
    <img src="/uploads/images/sab/news/ok.png" onerror="alert(2)" alt="ok">
    <img src="//evil.com/steal.png" alt="proto-rel-img">
    <img src="/&#0;../" alt="ctrl">
    <svg onload="alert(3)"><circle cx="5" cy="5" r="5"></circle></svg>
    <script src="https://evil.com/unclosed.js">
    <a href="javascript:alert(4)">JS Link</a>
    <a href="//evil.com/phish">Proto Relative</a>
    <a href="/wiki" target="hijack_frame">Internal Wiki</a>
    <a href="https://www.roblox.com/games/1">External Roblox</a>
</section>
HTML;

        $cleaned = $sanitizer->stripDangerous($dirtySystemLog);

        $this->assertStringContainsString('<section id="log-2026-09-04" class="update-batch" data-sab-update-log-date="2026-09-04">', $cleaned);
        $this->assertStringContainsString('<h4>Update Summary</h4>', $cleaned);
        $this->assertStringContainsString('<time datetime="2026-09-04">Sep 4, 2026</time>', $cleaned);
        $this->assertStringContainsString('<dl><dt>Krampus</dt><dd>Added</dd></dl>', $cleaned);
        $this->assertStringContainsString('<hr>', $cleaned);
        $this->assertStringContainsString('src="/uploads/images/sab/news/ok.png"', $cleaned);
        $this->assertStringContainsString('<a href="/wiki">Internal Wiki</a>', $cleaned);
        $this->assertStringContainsString('href="https://www.roblox.com/games/1" target="_blank" rel="nofollow noopener noreferrer"', $cleaned);

        $this->assertStringNotContainsString('onclick', strtolower($cleaned));
        $this->assertStringNotContainsString('onerror', strtolower($cleaned));
        $this->assertStringNotContainsString('onload', strtolower($cleaned));
        $this->assertStringNotContainsString('<svg', strtolower($cleaned));
        $this->assertStringNotContainsString('<script', strtolower($cleaned));
        $this->assertStringNotContainsString('javascript:', strtolower($cleaned));
        $this->assertStringNotContainsString('//evil.com', strtolower($cleaned));
        $this->assertStringNotContainsString('hijack_frame', $cleaned);

        $defaultCleaned = $sanitizer->sanitize($dirtySystemLog, HtmlSanitizerService::PROFILE_DEFAULT);
        $this->assertStringNotContainsString('<section', strtolower($defaultCleaned));
        $this->assertStringNotContainsString('data-sab-update-log-date', strtolower($defaultCleaned));
        $this->assertStringNotContainsString('//evil.com', strtolower($defaultCleaned));
    }

    public function test_schedule_registers_daily_exist_count_and_market_valuate_and_defaults_calculator_refresh_off(): void
    {
        Artisan::call('schedule:list');
        $schedule = app(Schedule::class);
        $events = collect($schedule->events());

        $existSync = $events->first(
            static fn ($event): bool => str_contains((string) $event->command, 'seo:sab-exist-count-sync --skip-catalogs')
        );
        $marketValuate = $events->first(
            static fn ($event): bool => str_contains((string) $event->command, 'seo:sab-market-valuate')
        );
        $calcRefresh = $events->first(
            static fn ($event): bool => str_contains((string) $event->command, 'seo:sab-calculator-refresh')
        );

        $this->assertNotNull($existSync);
        $this->assertNotNull($marketValuate);
        $this->assertNotNull($calcRefresh);

        if (getenv('SAB_CALCULATOR_SYNC_ENABLED') === false) {
            $this->assertFalse($calcRefresh->filtersPass($this->app));
        }
    }
}

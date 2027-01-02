<?php

namespace Tests\Feature;

use App\Mail\SabSubscriptionAlertMail;
use App\Mail\SabSubscriptionConfirmMail;
use App\Models\SeoGame;
use App\Models\SeoNewsArticle;
use App\Models\SeoSite;
use App\Services\Seo\SabEmailSubscriptionService;
use App\Services\Seo\SabEmailSubscriptionStore;
use App\Services\Seo\SabRenderService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\Concerns\CreatesTradeTables;
use Tests\TestCase;

class SabEmailSubscriptionTest extends TestCase
{
    use CreatesSabWikiTables;
    use CreatesTradeTables;

    private string $tempDir;

    private string $subscribersFile;

    private string $deliveriesFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = storage_path('framework/testing/sab-email-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($this->tempDir);

        $this->subscribersFile = $this->tempDir.'/sab-subscribers.json';
        $this->deliveriesFile = $this->tempDir.'/sab-email-deliveries.json';

        config([
            'sab.hosts.www' => 'www.sabex.lab',
            'sab.email_subscribers_path' => $this->subscribersFile,
            'sab.email_deliveries_path' => $this->deliveriesFile,
        ]);

        RateLimiter::clear('sab-email-sub:ip:127.0.0.1');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_double_opt_in_keeps_pending_off_disk_blocks_honeypot_and_activates_on_valid_token(): void
    {
        Mail::fake();

        // Honeypot silently succeeds without sending mail or writing files
        $this->postJson('http://www.sabex.lab/api/v1/email-subscriptions', [
            'email' => 'bot@example.com',
            'topics' => ['admin_abuse'],
            'website' => 'https://spam.example',
        ])->assertOk()->assertJson(['ok' => true]);

        Mail::assertNothingSent();
        $this->assertFileDoesNotExist($this->subscribersFile);

        // Validation rejects invalid email and empty topics
        $this->postJson('http://www.sabex.lab/api/v1/email-subscriptions', [
            'email' => 'not-an-email',
            'topics' => ['admin_abuse'],
        ])->assertStatus(422);

        $this->postJson('http://www.sabex.lab/api/v1/email-subscriptions', [
            'email' => 'PlayerOne@Example.com',
            'topics' => ['unknown_topic'],
        ])->assertStatus(422);

        // Real request sends confirm email and STILL writes zero pending data to disk
        $this->postJson('http://www.sabex.lab/api/v1/email-subscriptions', [
            'email' => '  PlayerOne@Example.com ',
            'topics' => ['admin_abuse', 'codes_news'],
            'locale' => 'en',
            'source_page' => '/wiki/admin-abuse',
            'website' => '',
        ])->assertOk()->assertJson([
            'ok' => true,
            'code' => 'CONFIRMATION_DISPATCHED',
        ]);

        $this->assertFileDoesNotExist($this->subscribersFile);

        $confirmUrl = '';
        Mail::assertSent(SabSubscriptionConfirmMail::class, function (SabSubscriptionConfirmMail $mail) use (&$confirmUrl): bool {
            $confirmUrl = $mail->confirmUrl;

            return $mail->hasTo('playerone@example.com')
                && $mail->topics === ['admin_abuse', 'codes_news'];
        });
        $this->assertNotSame('', $confirmUrl);

        // Tampered token fails with 400 and does not write to disk
        $this->get($confirmUrl.'tampered')
            ->assertStatus(400)
            ->assertHeader('X-Robots-Tag', 'noindex,nofollow');
        $this->assertFileDoesNotExist($this->subscribersFile);

        // Expired token fails with 400
        $service = app(SabEmailSubscriptionService::class);
        $expiredUrl = $service->buildConfirmUrl('playerone@example.com', ['admin_abuse'], 'en', '/wiki/admin-abuse', time() - 10);
        $this->get($expiredUrl)->assertStatus(400);
        $this->assertFileDoesNotExist($this->subscribersFile);

        // Valid confirm link activates subscriber in JSON ledger
        $confirmResp = $this->get($confirmUrl);
        $confirmResp->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex,nofollow')
            ->assertSee('Email Alerts Confirmed')
            ->assertSee('playerone@example.com');
        $this->assertStringContainsString('no-store', (string) $confirmResp->headers->get('Cache-Control'));

        $this->assertFileExists($this->subscribersFile);
        $store = app(SabEmailSubscriptionStore::class);
        $saved = $store->find('playerone@example.com');
        $this->assertNotNull($saved);
        $this->assertSame('active', $saved['status']);
        $this->assertSame(['admin_abuse', 'codes_news'], $saved['topics']);
        $this->assertSame('/wiki/admin-abuse', $saved['source_page']);
    }

    public function test_unsubscribe_get_is_scanner_safe_and_post_supports_per_topic_and_rfc8058_one_click(): void
    {
        $store = app(SabEmailSubscriptionStore::class);
        $service = app(SabEmailSubscriptionService::class);

        $store->confirm('trader@example.com', SabEmailSubscriptionStore::ALL_TOPICS, 'en', '/sab-value-list');

        $topicUnsubUrl = $service->buildUnsubscribeUrl('trader@example.com', 'admin_abuse');
        $allUnsubUrl = $service->buildUnsubscribeUrl('trader@example.com', 'all');

        // GET does NOT mutate subscriber (safe against email scanner prefetching)
        $this->get($topicUnsubUrl)
            ->assertOk()
            ->assertSee('Manage or Unsubscribe Email Alerts');
        $this->assertSame(SabEmailSubscriptionStore::ALL_TOPICS, $store->find('trader@example.com')['topics']);

        // POST per-topic removes only admin_abuse
        $this->post($topicUnsubUrl, ['topic' => 'admin_abuse'])
            ->assertOk()
            ->assertSee('Unsubscribed Successfully');

        $afterTopic = $store->find('trader@example.com');
        $this->assertSame('active', $afterTopic['status']);
        $this->assertSame(['codes_news', 'values_digest'], $afterTopic['topics']);

        // RFC 8058 One-Click POST unsubscribes all remaining topics
        $this->post($allUnsubUrl, ['List-Unsubscribe' => 'One-Click'])
            ->assertOk()
            ->assertSee('Unsubscribed');

        $afterAll = $store->find('trader@example.com');
        $this->assertSame('unsubscribed', $afterAll['status']);
        $this->assertSame([], $afterAll['topics']);
    }

    public function test_artisan_topic_broadcast_is_idempotent_and_includes_rfc8058_headers(): void
    {
        Mail::fake();

        $store = app(SabEmailSubscriptionStore::class);
        $store->confirm('alpha@example.com', ['admin_abuse', 'values_digest'], 'en', '/wiki/admin-abuse');
        $store->confirm('beta@example.com', ['codes_news'], 'en', '/steal-a-brainrot-codes');

        $this->artisan('seo:sab-email-stats')
            ->expectsOutputToContain('total=2 active=2 unsubscribed=0')
            ->assertSuccessful();

        $this->artisan('seo:sab-email-send', [
            'topic' => 'admin_abuse',
            '--campaign' => 'admin_abuse:2027-01-03-sat',
            '--subject' => 'Saturday Admin Abuse Starts in 45 Minutes',
        ])->assertSuccessful();

        Mail::assertSent(SabSubscriptionAlertMail::class, 1);
        Mail::assertSent(SabSubscriptionAlertMail::class, function (SabSubscriptionAlertMail $mail): bool {
            $headers = $mail->headers();

            return $mail->hasTo('alpha@example.com')
                && isset($headers->text['List-Unsubscribe'])
                && ($headers->text['List-Unsubscribe-Post'] ?? '') === 'List-Unsubscribe=One-Click';
        });

        // Re-running exact same campaign key sends 0 duplicate emails
        $this->artisan('seo:sab-email-send', [
            'topic' => 'admin_abuse',
            '--campaign' => 'admin_abuse:2027-01-03-sat',
        ])
            ->expectsOutputToContain('sent=0 skipped_duplicate=1')
            ->assertSuccessful();

        Mail::assertSent(SabSubscriptionAlertMail::class, 1);
    }

    public function test_subscribe_card_mounts_on_five_target_pages_and_leaves_calculator_untouched(): void
    {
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

        SeoNewsArticle::query()->create([
            'seo_site_id' => $site->id,
            'locale' => 'en',
            'slug' => 'test-subscribe-card-news',
            'title' => 'Test Subscribe Card News',
            'excerpt' => 'Short test excerpt.',
            'body_html' => '<p>Test article body.</p>',
            'status' => 'published',
            'published_at' => now(),
            'meta_title' => 'Test Subscribe Card News',
            'meta_description' => 'Test subscribe card news meta description.',
            'sort_order' => 1,
        ]);

        foreach ([
            '/wiki/admin-abuse',
            '/steal-a-brainrot-codes',
            '/sab-value-list',
            '/value-changes',
            '/news/test-subscribe-card-news',
        ] as $mountedPath) {
            $html = (string) $this->get('http://www.sabex.lab'.$mountedPath)->assertOk()->getContent();
            $this->assertStringContainsString('data-sab-subscribe-form', $html, "Expected subscribe card on {$mountedPath}");
        }

        $calcHtml = (string) $this->get('http://www.sabex.lab/steal-a-brainrot-trading-calculator')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-sab-subscribe-form', $calcHtml);
    }
}

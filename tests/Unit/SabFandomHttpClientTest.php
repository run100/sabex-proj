<?php

namespace Tests\Unit;

use App\Models\SeoGame;
use App\Services\Seo\SabCanonicalExistCountService;
use App\Services\Seo\SabExistCountSyncService;
use App\Services\Seo\SabFandomHttpClient;
use App\Services\Seo\SabWikiAdminAbuseScheduleService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SabFandomHttpClientTest extends TestCase
{
    public function test_direct_200_does_not_call_scraper_api(): void
    {
        config(['services.scraper_api.key' => 'secret-test-key']);

        Http::fake([
            'https://stealabrainrot.fandom.com/*' => Http::response(['query' => ['pages' => []]], 200),
            'https://api.scraperapi.com*' => Http::response(['should_not' => 'call'], 500),
        ]);

        $resp = app(SabFandomHttpClient::class)->getJson(
            'https://stealabrainrot.fandom.com/api.php',
            ['action' => 'query', 'format' => 'json'],
        );

        $this->assertTrue($resp->successful());
        Http::assertSentCount(1);
    }

    public function test_direct_403_without_scraper_key_returns_403(): void
    {
        config(['services.scraper_api.key' => '']);

        Http::fake([
            'https://stealabrainrot.fandom.com/*' => Http::response(['error' => 'forbidden'], 403),
        ]);

        $resp = app(SabFandomHttpClient::class)->getJson(
            'https://stealabrainrot.fandom.com/api.php',
            ['action' => 'query', 'format' => 'json'],
        );

        $this->assertSame(403, $resp->status());
        Http::assertSentCount(1);
    }

    public function test_direct_403_falls_back_to_scraper_api_standard(): void
    {
        config([
            'services.scraper_api.key' => 'secret-test-key',
            'services.scraper_api.url' => 'https://api.scraperapi.com',
        ]);

        Http::fake([
            'https://stealabrainrot.fandom.com/*' => Http::response('blocked', 403),
            'https://api.scraperapi.com*' => Http::response(['parse' => ['wikitext' => 'hello']], 200, ['sa-credit-cost' => '1']),
        ]);

        $resp = app(SabFandomHttpClient::class)->getJson(
            'https://stealabrainrot.fandom.com/api.php',
            ['action' => 'parse', 'page' => 'Admin Abuse', 'format' => 'json'],
        );

        $this->assertSame(200, $resp->status());
        $this->assertSame('hello', $resp->json('parse.wikitext'));

        Http::assertSent(function (Request $request): bool {
            if (! str_starts_with($request->url(), 'https://api.scraperapi.com')) {
                return false;
            }
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);

            return ($params['api_key'] ?? '') === 'secret-test-key'
                && ! isset($params['premium'])
                && ($params['url'] ?? '') === 'https://stealabrainrot.fandom.com/api.php?action=parse&page=Admin%20Abuse&format=json';
        });
    }

    public function test_scraper_standard_failure_upgrades_to_premium(): void
    {
        config([
            'services.scraper_api.key' => 'secret-test-key',
            'services.scraper_api.url' => 'https://api.scraperapi.com',
        ]);

        Http::fake([
            'https://stealabrainrot.fandom.com/*' => Http::response('blocked', 403),
            'https://api.scraperapi.com*' => Http::sequence()
                ->push('upstream error', 500)
                ->push(['ok' => true], 200),
        ]);

        $resp = app(SabFandomHttpClient::class)->getJson(
            'https://stealabrainrot.fandom.com/api.php',
            ['action' => 'query', 'format' => 'json'],
        );

        $this->assertTrue($resp->json('ok'));
        Http::assertSent(function (Request $request): bool {
            if (! str_starts_with($request->url(), 'https://api.scraperapi.com')) {
                return false;
            }
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);

            return ($params['premium'] ?? '') === 'true';
        });
    }

    public function test_scraper_all_failures_redact_api_key(): void
    {
        config([
            'services.scraper_api.key' => 'super-secret-value-123',
            'services.scraper_api.url' => 'https://api.scraperapi.com',
        ]);

        Http::fake([
            'https://stealabrainrot.fandom.com/*' => Http::response('blocked', 403),
            'https://api.scraperapi.com*' => Http::response('failed api_key=super-secret-value-123', 403),
        ]);

        try {
            app(SabFandomHttpClient::class)->getJson(
                'https://stealabrainrot.fandom.com/api.php',
                ['action' => 'query', 'format' => 'json'],
            );
            $this->fail('Expected RuntimeException when all attempts fail.');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('super-secret-value-123', $e->getMessage());
            $this->assertStringContainsString('direct: HTTP 403', $e->getMessage());
        }
    }

    public function test_exist_count_sync_and_schedule_service_fall_back_on_403(): void
    {
        config([
            'services.scraper_api.key' => 'secret-test-key',
            'services.scraper_api.url' => 'https://api.scraperapi.com',
        ]);

        Http::fake([
            'https://stealabrainrot.fandom.com/*' => Http::response('blocked', 403),
            'https://api.scraperapi.com*' => function (Request $request) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);
                $target = (string) ($params['url'] ?? '');
                if (str_contains($target, 'Exist%20Counts') || str_contains($target, 'Exist Counts') || str_contains($target, 'Module%3AExisting')) {
                    return Http::response([
                        'query' => [
                            'pages' => [
                                [
                                    'title' => 'Exist Counts',
                                    'revisions' => [[
                                        'timestamp' => '2026-12-28T00:00:00Z',
                                        'slots' => ['main' => ['*' => "== Known Exists ==\n{| class=\"wikitable\"\n! Name !! Exists\n|-\n| [[Noobini]] || 123\n|}"]],
                                    ]],
                                ],
                                [
                                    'title' => 'Module:Existing',
                                    'revisions' => [[
                                        'timestamp' => '2026-12-28T00:00:00Z',
                                        'slots' => ['main' => ['*' => "return {\n  ['Noobini'] = { exist = '123' }\n}"]],
                                    ]],
                                ],
                            ],
                        ],
                    ], 200);
                }

                return Http::response([
                    'parse' => [
                        'wikitext' => 'Admin Abuse starts at 3:00 PM EST on Saturday.',
                        'categories' => [],
                    ],
                ], 200);
            },
        ]);

        $syncService = new SabExistCountSyncService(app(SabCanonicalExistCountService::class));
        $payload = $syncService->fetchFromFandom(10);
        $this->assertSame('2026-12-28T00:00:00Z', $payload['page_updated_at']);

        $game = new SeoGame([
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
            'settings_json' => [],
        ]);
        $scheduleResult = app(SabWikiAdminAbuseScheduleService::class)->refresh($game, true, true, 10);
        $this->assertSame([], $scheduleResult['errors']);
    }
}

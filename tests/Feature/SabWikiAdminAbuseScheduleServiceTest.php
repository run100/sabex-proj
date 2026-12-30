<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoSite;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabWikiAdminAbuseScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\TestCase;

class SabWikiAdminAbuseScheduleServiceTest extends TestCase
{
    use CreatesSabWikiTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSeoTables();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_dry_run_parses_both_sources_without_writing_game_settings(): void
    {
        $game = $this->seedGame();
        Http::fake($this->sourceResponses(
            'Every Saturday, usually at 3PM EST. Admin Abuse lasts 30-45 minutes and may include Lucky Blocks.',
            'Every Tuesday at 6:00pm EST. Taco Tuesday lasts 30 to 60 minutes.',
        ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-01 12:00:00', 'America/New_York'));

        $result = app(SabWikiAdminAbuseScheduleService::class)->preview($game);

        $this->assertTrue($result['dry_run']);
        $this->assertTrue($result['changed']);
        $this->assertSame('Saturday', $result['data']['admin_abuse']['weekday']);
        $this->assertSame('15:00', $result['data']['admin_abuse']['time']);
        $this->assertSame('Tuesday', $result['data']['taco_tuesday']['weekday']);
        $this->assertSame('18:00', $result['data']['taco_tuesday']['time']);
        $this->assertSame([], $game->fresh()->settings_json);
    }

    public function test_manual_schedule_is_not_overwritten_and_past_next_date_is_recomputed(): void
    {
        $game = $this->seedGame([
            'sab_wiki' => [
                'admin_abuse' => [
                    'manual_override' => true,
                    'admin_abuse' => [
                        'weekday' => 'Saturday',
                        'time' => '14:00',
                        'next_event_at' => '2026-08-29T14:00:00-04:00',
                        'status' => 'confirmed',
                        'source' => 'manual',
                    ],
                ],
            ],
        ]);
        Http::fake($this->sourceResponses(
            'Every Saturday at 3PM EST. Admin Abuse lasts 30 minutes.',
            'Every Tuesday at 6PM EST.',
        ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-01 12:00:00', 'America/New_York'));

        app(SabWikiAdminAbuseScheduleService::class)->sync($game);
        $stored = $game->fresh()->settings_json;

        $this->assertSame('14:00', data_get($stored, 'sab_wiki.admin_abuse.admin_abuse.time'));
        $this->assertSame('manual', data_get($stored, 'sab_wiki.admin_abuse.confidence'));
        $this->assertSame('18:00', data_get($stored, 'sab_wiki.admin_abuse.taco_tuesday.time'));
        $page = app(SabWikiAdminAbuseScheduleService::class)->pageData($game->fresh(), CarbonImmutable::now('America/New_York'));
        $this->assertSame('2026-09-05', substr((string) data_get($page, 'admin_abuse.next_event_at'), 0, 10));
    }

    public function test_source_failure_keeps_last_successful_schedule(): void
    {
        $game = $this->seedGame([
            'sab_wiki' => [
                'admin_abuse' => [
                    'status' => 'confirmed',
                    'source_checked_at' => '2026-08-31T12:00:00+00:00',
                    'admin_abuse' => ['weekday' => 'Saturday', 'time' => '15:00', 'status' => 'confirmed'],
                    'taco_tuesday' => ['weekday' => 'Tuesday', 'time' => '18:00', 'status' => 'confirmed'],
                ],
            ],
        ]);
        Http::fake(fn () => Http::response([], 503));

        $result = app(SabWikiAdminAbuseScheduleService::class)->sync($game);

        $this->assertNotEmpty($result['errors']);
        $this->assertSame('2026-08-31T12:00:00+00:00', data_get($result['data'], 'source_checked_at'));
        $this->assertSame('15:00', data_get($game->fresh()->settings_json, 'sab_wiki.admin_abuse.admin_abuse.time'));
        $this->assertSame('18:00', data_get($game->fresh()->settings_json, 'sab_wiki.admin_abuse.taco_tuesday.time'));
    }

    public function test_page_data_reports_today_live_upcoming_and_not_confirmed_states(): void
    {
        $game = $this->seedGame([
            'sab_wiki' => [
                'admin_abuse' => [
                    'status' => 'confirmed',
                    'admin_abuse' => [
                        'weekday' => 'Saturday',
                        'time' => '15:00',
                        'duration_max_minutes' => 45,
                        'status' => 'confirmed',
                    ],
                    'taco_tuesday' => [
                        'weekday' => 'Tuesday',
                        'time' => '18:00',
                        'duration_max_minutes' => 60,
                        'status' => 'confirmed',
                    ],
                ],
            ],
        ]);
        $service = app(SabWikiAdminAbuseScheduleService::class);

        $today = $service->pageData($game, CarbonImmutable::parse('2026-09-01 17:00:00', 'America/New_York'));
        $this->assertSame('today', $today['status']);
        $this->assertSame('today', $today['taco_tuesday']['status']);

        $live = $service->pageData($game, CarbonImmutable::parse('2026-09-01 18:30:00', 'America/New_York'));
        $this->assertSame('live', $live['status']);
        $this->assertTrue($live['taco_tuesday']['is_live']);

        $upcoming = $service->pageData($game, CarbonImmutable::parse('2026-09-01 20:00:00', 'America/New_York'));
        $this->assertSame('upcoming', $upcoming['status']);
        $this->assertSame('2026-09-05', substr($upcoming['admin_abuse']['next_event_at'], 0, 10));

        $game->forceFill(['settings_json' => []])->save();
        $unknown = $service->pageData($game->fresh(), CarbonImmutable::parse('2026-09-01 20:00:00', 'America/New_York'));
        $this->assertSame('not_confirmed', $unknown['status']);
        $this->assertSame([], $unknown['timezone_rows']);
    }

    public function test_page_data_converts_next_occurrence_into_player_timezones(): void
    {
        $game = $this->seedGame([
            'sab_wiki' => [
                'admin_abuse' => [
                    'status' => 'confirmed',
                    'admin_abuse' => [
                        'weekday' => 'Saturday',
                        'time' => '15:00',
                        'duration_min_minutes' => 30,
                        'duration_max_minutes' => 45,
                        'status' => 'confirmed',
                    ],
                    'taco_tuesday' => [
                        'weekday' => 'Tuesday',
                        'time' => '18:00',
                        'duration_min_minutes' => 30,
                        'duration_max_minutes' => 60,
                        'status' => 'confirmed',
                    ],
                ],
            ],
        ]);

        $page = app(SabWikiAdminAbuseScheduleService::class)->pageData(
            $game,
            CarbonImmutable::parse('2026-09-01 12:00:00', 'America/New_York'),
        );
        $zones = collect($page['timezone_rows'])->keyBy('id');

        $this->assertSame('2026-09-05T12:00:00-07:00', $zones['pacific']['admin_abuse']['datetime']);
        $this->assertSame('2026-09-05T19:00:00+00:00', $zones['utc']['admin_abuse']['datetime']);
        $this->assertSame('2026-09-06T03:00:00+08:00', $zones['singapore']['admin_abuse']['datetime']);
        $this->assertSame('2026-09-01T15:00:00-07:00', $zones['pacific']['taco_tuesday']['datetime']);
        $this->assertCount(13, $page['timezone_rows']);
    }

    public function test_new_york_display_switches_from_edt_to_est_after_daylight_saving_time(): void
    {
        $game = $this->seedGame([
            'sab_wiki' => [
                'admin_abuse' => [
                    'status' => 'confirmed',
                    'admin_abuse' => [
                        'weekday' => 'Saturday',
                        'time' => '15:00',
                        'status' => 'confirmed',
                    ],
                ],
            ],
        ]);

        $page = app(SabWikiAdminAbuseScheduleService::class)->pageData(
            $game,
            CarbonImmutable::parse('2026-11-03 12:00:00', 'America/New_York'),
        );

        $this->assertSame('Nov 7, 2026 at 3:00 PM EST', $page['admin_abuse']['eastern_time']);
        $this->assertSame('EST', $page['admin_abuse']['timezone_label']);
        $this->assertSame('12:00 PM PST', $page['admin_abuse']['pacific_clock']);
        $this->assertSame('8:00 PM UTC', $page['admin_abuse']['utc_clock']);
        $this->assertSame('12:00 PM PST (3:00 PM EST)', $page['admin_abuse']['dual_clock']);
        $this->assertSame('Nov 7, 2026 at 12:00 PM PST / 3:00 PM EST (8:00 PM UTC)', $page['admin_abuse']['full_dual_time']);
        $this->assertSame('11:00 AM PST (2:00 PM EST)', $page['admin_abuse']['early_bird_dual_clock']);
    }

    public function test_page_data_computes_next_up_verdict_and_special_window(): void
    {
        $game = $this->seedGame([
            'sab_wiki' => [
                'admin_abuse' => [
                    'status' => 'confirmed',
                    'admin_abuse' => [
                        'weekday' => 'Saturday',
                        'time' => '15:00',
                        'duration_min_minutes' => 30,
                        'duration_max_minutes' => 45,
                        'status' => 'confirmed',
                    ],
                    'taco_tuesday' => [
                        'weekday' => 'Tuesday',
                        'time' => '18:00',
                        'duration_min_minutes' => 30,
                        'duration_max_minutes' => 60,
                        'status' => 'confirmed',
                    ],
                ],
            ],
        ]);
        $service = app(SabWikiAdminAbuseScheduleService::class);

        // Sunday Dec 27, 2026: no scheduled window today, next up is Taco Tuesday Dec 29.
        $sunday = $service->pageData(
            $game,
            CarbonImmutable::parse('2026-12-27 12:00:00', 'America/New_York'),
        );
        $this->assertSame('no_window_today', $sunday['today_verdict']);
        $this->assertSame('taco_tuesday', $sunday['next_up']['key']);
        $this->assertIsInt($sunday['next_up']['unix_ts']);
        $this->assertNotEmpty($sunday['next_up']['ends_at']);
        $this->assertNull($sunday['special_window']);

        // Future special window overrides next_up.
        $withSpecial = $service->pageData(
            $game,
            CarbonImmutable::parse('2026-12-27 12:00:00', 'America/New_York'),
            [
                'label' => 'New Year Bonus Window',
                'start_at' => '2026-12-28T15:00:00-05:00',
                'duration_min_minutes' => 30,
                'duration_max_minutes' => 45,
            ],
        );
        $this->assertNotNull($withSpecial['special_window']);
        $this->assertSame('special_window', $withSpecial['next_up']['key']);
        $this->assertSame('New Year Bonus Window', $withSpecial['next_up']['label']);

        // Expired special window is ignored automatically.
        $withExpired = $service->pageData(
            $game,
            CarbonImmutable::parse('2026-12-27 12:00:00', 'America/New_York'),
            [
                'label' => 'Expired Holiday Window',
                'start_at' => '2026-12-25T15:00:00-05:00',
                'duration_min_minutes' => 30,
                'duration_max_minutes' => 45,
            ],
        );
        $this->assertNull($withExpired['special_window']);
        $this->assertSame('taco_tuesday', $withExpired['next_up']['key']);
    }

    public function test_admin_abuse_log_command_upserts_entry_in_override_file(): void
    {
        $tmpPath = storage_path('framework/testing-admin-abuse-updates.json');
        @unlink($tmpPath);

        try {
            $this->artisan('seo:sab-admin-abuse-log', [
                '--path' => $tmpPath,
                '--date' => '2026-12-29',
                '--type' => 'taco_tuesday',
                '--title' => 'Taco Tuesday Dec 29 Test Window',
                '--luck' => '10x Luck',
                '--summary' => 'Logged test summary.',
                '--highlight' => ['Bullet one', 'Bullet two'],
                '--items' => 'garama-and-madundung,cerberus',
                '--codes' => 'TESTCODE:Limited 50 stock',
            ])->assertExitCode(0);

            $decoded = json_decode((string) file_get_contents($tmpPath), true);
            $this->assertSame('2026-12-29', $decoded['verified_at']);
            $this->assertCount(1, $decoded['entries']);
            $this->assertSame('taco_tuesday', $decoded['entries'][0]['window_type']);
            $this->assertSame(['garama-and-madundung', 'cerberus'], $decoded['entries'][0]['featured_item_slugs']);
            $this->assertSame('TESTCODE', $decoded['entries'][0]['codes_dropped'][0]['code']);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_auto_collect_preserves_manual_updates_and_is_idempotent(): void
    {
        $game = $this->seedGame();
        \App\Models\SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'festivora',
            'name' => 'Festivora',
            'display_name' => 'Festivora',
            'rarity' => 'Secret',
            'is_listed' => true,
            'is_publish_html' => true,
        ]);

        Http::fake([
            'https://stealabrainrot.fandom.com/api.php*' => function ($request) {
                $page = (string) $request->data()['page'];
                if ($page === 'Admin Abuse') {
                    return Http::response([
                        'parse' => ['wikitext' => ['*' => 'Every Saturday at 3PM EST. Admin Abuse lasts 30-45 minutes.']],
                    ]);
                }
                if ($page === 'Taco Tuesday') {
                    return Http::response([
                        'parse' => ['wikitext' => ['*' => 'Every Tuesday at 6PM EST. Taco Tuesday lasts 30-60 minutes.']],
                    ]);
                }

                return Http::response([
                    'parse' => [
                        'wikitext' => [
                            '*' => "== Update 81 ==\nDecember 28, 2026\n* Peak '''45x Luck''' window with [[Festivora]] showcase drop.\n* Bonus event timer adjustments.\n\n== Update 80 ==\nDecember 19, 2026\n* Should be skipped because manual entry already covers Update 80.\n",
                        ],
                    ],
                ]);
            },
        ]);

        $tmpPath = storage_path('framework/testing-admin-abuse-auto.json');
        file_put_contents($tmpPath, json_encode([
            'verified_at' => '2026-12-27',
            'special_window' => null,
            'entries' => [
                [
                    'id' => '2026-12-25-update-80-manual',
                    'date' => '2026-12-25',
                    'window_type' => 'holiday_special',
                    'badge' => 'Holiday 40x Peak',
                    'title' => 'Update 80 Christmas Windows',
                    'summary' => 'Manual curated entry.',
                    'highlights' => [],
                    'featured_item_slugs' => ['festivora'],
                    'codes_dropped' => [],
                    'news_slug' => '',
                ],
            ],
        ], JSON_PRETTY_PRINT));

        try {
            $this->artisan('seo:sab-admin-abuse-log', [
                '--auto-collect' => true,
                '--path' => $tmpPath,
            ])->assertExitCode(0);

            $decoded = json_decode((string) file_get_contents($tmpPath), true);
            $ids = array_column($decoded['entries'], 'id');
            $this->assertContains('2026-12-25-update-80-manual', $ids);
            $this->assertNotContains('auto-fandom-update-80', $ids);
            $this->assertContains('auto-fandom-update-81', $ids);

            $u81 = collect($decoded['entries'])->firstWhere('id', 'auto-fandom-update-81');
            $this->assertSame('auto_fandom', $u81['source']);
            $this->assertSame('45x Luck', $u81['luck_multiplier']);
            $this->assertSame('2026-12-28', $u81['date']);
            $this->assertContains('festivora', $u81['featured_item_slugs']);

            // Second run must be idempotent.
            $this->artisan('seo:sab-admin-abuse-log', [
                '--auto-collect' => true,
                '--path' => $tmpPath,
            ])->assertExitCode(0);
            $decodedAgain = json_decode((string) file_get_contents($tmpPath), true);
            $this->assertCount(count($decoded['entries']), $decodedAgain['entries']);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_auto_collect_exports_schedule_snapshot_and_apply_snapshot_imports_offline(): void
    {
        $game = $this->seedGame();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-27 12:00:00', 'America/New_York'));
        Http::fake($this->sourceResponses(
            'Every Saturday at 3PM EST. Admin Abuse lasts 30-45 minutes and may include Lucky Blocks.',
            'Every Tuesday at 6:00pm EST. Taco Tuesday lasts 30 to 60 minutes.',
        ));

        $tmpPath = storage_path('framework/testing-admin-abuse-snapshot.json');
        file_put_contents($tmpPath, json_encode([
            'verified_at' => '2026-12-25',
            'special_window' => null,
            'entries' => [],
        ], JSON_PRETTY_PRINT));

        try {
            $this->artisan('seo:sab-admin-abuse-log', [
                '--auto-collect' => true,
                '--path' => $tmpPath,
            ])->assertExitCode(0);

            $decoded = json_decode((string) file_get_contents($tmpPath), true);
            $this->assertIsArray($decoded['schedule_snapshot']['admin_abuse'] ?? null);
            $this->assertIsArray($decoded['schedule_snapshot']['taco_tuesday'] ?? null);
            $this->assertNull($decoded['schedule_snapshot']['last_error'] ?? null);

            $game->forceFill([
                'settings_json' => [
                    'sab_wiki' => [
                        'admin_abuse' => [
                            'status' => 'confirmed',
                            'last_error' => 'HTTP 403',
                            'source_checked_at' => '2026-12-25T13:00:00+00:00',
                            'admin_abuse' => [
                                'weekday' => 'Saturday',
                                'time' => '15:00',
                                'next_event_at' => '2026-09-05T15:00:00-04:00',
                                'status' => 'confirmed',
                            ],
                        ],
                    ],
                ],
            ])->save();

            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(fn () => throw new \RuntimeException('No network allowed during offline import'));

            $this->artisan('seo:sab-admin-abuse-log', [
                '--apply-snapshot' => true,
                '--path' => $tmpPath,
            ])->assertExitCode(0);

            $stored = data_get($game->fresh()->settings_json, 'sab_wiki.admin_abuse', []);
            $this->assertNull($stored['last_error'] ?? null);
            $this->assertSame('2027-01-02T15:00:00-05:00', data_get($stored, 'admin_abuse.next_event_at'));
            $this->assertSame('2026-12-29T18:00:00-05:00', data_get($stored, 'taco_tuesday.next_event_at'));
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_manual_cli_set_and_clear_schedule_works_offline(): void
    {
        $game = $this->seedGame([
            'sab_wiki' => [
                'admin_abuse' => [
                    'status' => 'confirmed',
                    'last_error' => 'HTTP 403',
                    'admin_abuse' => [
                        'weekday' => 'Saturday',
                        'time' => '15:00',
                        'next_event_at' => '2027-01-02T15:00:00-05:00',
                        'status' => 'confirmed',
                    ],
                ],
            ],
        ]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-27 12:00:00', 'America/New_York'));
        Http::fake(fn () => throw new \RuntimeException('No network allowed during manual CLI update'));

        $tmpPath = storage_path('framework/testing-admin-abuse-manual.json');
        file_put_contents($tmpPath, json_encode([
            'verified_at' => '2026-12-27',
            'schedule_snapshot' => [
                'status' => 'confirmed',
                'timezone' => 'America/New_York',
                'source_checked_at' => '2026-12-27T17:00:00+00:00',
                'last_error' => null,
                'admin_abuse' => [
                    'weekday' => 'Saturday',
                    'time' => '15:00',
                    'timezone' => 'America/New_York',
                    'next_event_at' => '2027-01-02T15:00:00-05:00',
                    'duration_min_minutes' => 30,
                    'duration_max_minutes' => 45,
                    'status' => 'confirmed',
                ],
                'taco_tuesday' => [
                    'weekday' => 'Tuesday',
                    'time' => '18:00',
                    'timezone' => 'America/New_York',
                    'next_event_at' => '2026-12-29T18:00:00-05:00',
                    'duration_min_minutes' => 30,
                    'duration_max_minutes' => 60,
                    'status' => 'confirmed',
                ],
            ],
            'entries' => [],
        ], JSON_PRETTY_PRINT));

        try {
            $this->artisan('seo:sab-admin-abuse-log', [
                '--set-admin-abuse' => '2027-01-02T14:00:00-05:00',
                '--set-taco-tuesday' => 'Tuesday@18:30',
            ])->assertExitCode(0);

            $stored = data_get($game->fresh()->settings_json, 'sab_wiki.admin_abuse', []);
            $this->assertNull($stored['last_error'] ?? null);
            $this->assertSame('manual', $stored['confidence'] ?? null);
            $this->assertSame('14:00', data_get($stored, 'manual.admin_abuse.time'));
            $this->assertSame('18:30', data_get($stored, 'manual.taco_tuesday.time'));

            $page = app(SabWikiAdminAbuseScheduleService::class)->pageData(
                $game->fresh(),
                CarbonImmutable::parse('2026-12-27 12:00:00', 'America/New_York'),
            );
            $this->assertSame('Jan 2, 2027 at 2:00 PM EST', $page['admin_abuse']['eastern_time']);
            $this->assertSame('Dec 29, 2026 at 6:30 PM EST', $page['taco_tuesday']['eastern_time']);

            $this->artisan('seo:sab-admin-abuse-log', [
                '--clear-manual' => true,
                '--apply-snapshot' => true,
                '--path' => $tmpPath,
            ])->assertExitCode(0);

            $restored = data_get($game->fresh()->settings_json, 'sab_wiki.admin_abuse', []);
            $this->assertArrayNotHasKey('manual', $restored);
            $this->assertSame('15:00', data_get($restored, 'admin_abuse.time'));
            $this->assertSame('18:00', data_get($restored, 'taco_tuesday.time'));
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_internal_admin_abuse_sync_endpoint_enforces_token_and_updates_game_and_file(): void
    {
        $game = $this->seedGame([
            'sab_wiki' => [
                'admin_abuse' => [
                    'status' => 'confirmed',
                    'last_error' => 'HTTP 403',
                    'manual' => [
                        'taco_tuesday' => [
                            'weekday' => 'Tuesday',
                            'time' => '19:00',
                            'status' => 'confirmed',
                            'source' => 'manual',
                            'manual' => true,
                        ],
                    ],
                ],
            ],
        ]);
        $tmpPath = storage_path('framework/testing-internal-sync-updates.json');
        @unlink($tmpPath);
        config([
            'sab.admin_abuse_sync_token' => '',
            'sab.admin_abuse_updates_path' => $tmpPath,
        ]);

        $payload = [
            'verified_at' => '2026-12-27',
            'special_window' => null,
            'schedule_snapshot' => [
                'status' => 'confirmed',
                'timezone' => 'America/New_York',
                'source_checked_at' => '2026-12-27T11:30:00+00:00',
                'last_error' => 'should be stripped',
                'admin_abuse' => [
                    'weekday' => 'Saturday',
                    'time' => '15:00',
                    'next_event_at' => '2027-01-02T15:00:00-05:00',
                    'status' => 'confirmed',
                ],
                'taco_tuesday' => [
                    'weekday' => 'Tuesday',
                    'time' => '18:00',
                    'next_event_at' => '2026-12-29T18:00:00-05:00',
                    'status' => 'confirmed',
                ],
            ],
            'entries' => [
                [
                    'id' => '2026-12-27-sync-test',
                    'date' => '2026-12-27',
                    'window_type' => 'saturday',
                    'title' => 'Synced Window Entry',
                ],
            ],
        ];

        try {
            $this->postJson('/api/internal/admin-abuse/sync', $payload)->assertStatus(503);

            config(['sab.admin_abuse_sync_token' => 'secret-sync-token-123']);
            $this->postJson('/api/internal/admin-abuse/sync', $payload)->assertStatus(401);
            $this->withToken('wrong-token')->postJson('/api/internal/admin-abuse/sync', $payload)->assertStatus(401);

            $resp = $this->withToken('secret-sync-token-123')
                ->postJson('/api/internal/admin-abuse/sync', $payload)
                ->assertOk()
                ->assertJson([
                    'ok' => true,
                    'schedule_updated' => true,
                    'entries_count' => 1,
                    'source_checked_at' => '2026-12-27T11:30:00+00:00',
                ]);
            $this->assertNotNull($resp->json());

            $stored = data_get($game->fresh()->settings_json, 'sab_wiki.admin_abuse', []);
            $this->assertNull($stored['last_error'] ?? null);
            $this->assertSame('2027-01-02T15:00:00-05:00', data_get($stored, 'admin_abuse.next_event_at'));
            $this->assertSame('19:00', data_get($stored, 'manual.taco_tuesday.time'));

            $written = json_decode((string) file_get_contents($tmpPath), true);
            $this->assertSame('2026-12-27', $written['verified_at']);
            $this->assertNull($written['schedule_snapshot']['last_error'] ?? null);
            $this->assertSame('2026-12-27-sync-test', $written['entries'][0]['id']);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_admin_abuse_log_command_push_sends_bearer_payload(): void
    {
        $tmpPath = storage_path('framework/testing-push-updates.json');
        file_put_contents($tmpPath, json_encode([
            'verified_at' => '2026-12-27',
            'schedule_snapshot' => [
                'status' => 'confirmed',
                'admin_abuse' => ['weekday' => 'Saturday', 'time' => '15:00', 'status' => 'confirmed'],
            ],
            'entries' => [['id' => 'entry-1', 'title' => 'Entry One']],
        ], JSON_PRETTY_PRINT));

        Http::fake([
            'https://sabexistcount.com/api/internal/admin-abuse/sync' => Http::response(['ok' => true], 200),
        ]);

        try {
            $this->artisan('seo:sab-admin-abuse-log', [
                '--push' => true,
                '--path' => $tmpPath,
                '--push-url' => 'https://sabexistcount.com/api/internal/admin-abuse/sync',
                '--push-token' => 'cli-push-token',
            ])->assertExitCode(0);

            Http::assertSent(function ($request) {
                return $request->url() === 'https://sabexistcount.com/api/internal/admin-abuse/sync'
                    && $request->hasHeader('Authorization', 'Bearer cli-push-token')
                    && str_contains((string) ($request->header('User-Agent')[0] ?? ''), 'Mozilla/5.0')
                    && data_get($request->data(), 'verified_at') === '2026-12-27'
                    && data_get($request->data(), 'entries.0.id') === 'entry-1';
            });
        } finally {
            @unlink($tmpPath);
        }
    }

    /** @param array<string, mixed> $settings */
    private function seedGame(array $settings = []): SeoGame
    {
        $site = SeoSite::query()->updateOrCreate(
            ['slug' => SabRenderService::SITE_SLUG],
            [
                'name' => 'SAB Exist Count',
                'domain' => 'sabexistcount.com',
                'base_url' => 'https://sabexistcount.com',
                'output_path' => 'website/sab-exist-count',
                'settings_json' => SabRenderService::defaultSiteSettings(),
            ],
        );

        return SeoGame::query()->updateOrCreate(
            ['seo_site_id' => $site->id, 'slug' => 'steal-a-brainrot'],
            [
                'name' => 'Steal a Brainrot',
                'source_url' => '',
                'settings_json' => $settings,
            ],
        );
    }

    /** @return array<string, callable> */
    private function sourceResponses(string $admin, string $taco): array
    {
        return [
            'https://stealabrainrot.fandom.com/api.php*' => function ($request) use ($admin, $taco) {
                $page = (string) $request->data()['page'];

                return Http::response([
                    'parse' => [
                        'wikitext' => ['*' => $page === 'Admin Abuse' ? $admin : $taco],
                    ],
                ]);
            },
        ];
    }
}

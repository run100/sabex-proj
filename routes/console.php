<?php

use App\Models\SeoNewsArticle;
use App\Models\SeoSite;
use App\Services\Seo\HtmlSanitizerService;
use App\Services\Seo\SabCalculatorCatalogService;
use App\Services\Seo\SabEmailBroadcastService;
use App\Services\Seo\SabEmailSubscriptionStore;
use App\Services\Seo\SabExistCountCatalogService;
use App\Services\Seo\SabGeoflowFileSyncService;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabRotCalculatorSyncService;
use App\Services\Seo\SabSitemapBuilder;
use App\Services\Seo\SabWikiCatalogService;
use App\Services\Seo\SabWikiMissingItemsService;
use App\Services\Trades\TradeListingService;
use App\Support\TradeSchema;
use Carbon\Carbon;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('seo:trade-expire', function () {
    if (! TradeSchema::ready()) {
        $this->warn('seo_trade_* tables are not installed.');

        return 0;
    }
    $count = app(TradeListingService::class)->expireDue();
    $this->info('Expired trades: '.$count);

    return 0;
})->purpose('Expire open and pending SAB trades past expires_at');

Artisan::command('seo:sab-calculator-refresh', function () {
    try {
        $result = app(SabRotCalculatorSyncService::class)->refresh(
            fn (string $message) => $this->line($message),
        );
        $this->info('SAB calculator refresh completed.');
        $this->line('synced_at: '.$result['synced_at']);
        $this->line('duration_ms: '.$result['duration_ms']);
        $this->line('Remote: brainrots='.$result['remote_brainrots'].' mutations='.$result['remote_mutations'].' traits='.$result['remote_traits']);
        $this->line('Items: processed='.$result['items'].' new='.$result['new_items']);
        if ((int) $result['new_items'] > 0) {
            $this->line('New slugs: '.implode(', ', $result['new_item_slugs']));
        }
        $this->line('Mutations: upserted='.$result['mutations_upserted'].' new='.$result['new_mutations']);
        $this->line('Current values: '.$result['current_values'].' changed='.$result['values_changed'].' unchanged='.$result['values_unchanged']);
        $this->line('Observations: '.$result['observations']);
        $this->line('JSON files: '.$result['json_files']);
        $this->line('Traits: '.$result['traits'].' new='.$result['new_traits']);
        $this->line('Images downloaded: '.$result['images_downloaded']);
        $this->line('Meta: '.$result['meta_path']);
        $this->line('Catalog: version='.$result['catalog_version']
            .' items='.$result['catalog_items']
            .' mutations='.$result['catalog_mutations']
            .' chunks='.$result['catalog_chunks']
            .' value_rows='.$result['catalog_value_list_rows']
            .' bytes='.$result['catalog_bytes']);
        $this->line('Catalog manifest: '.$result['catalog_manifest_path']);
        Log::info('seo.sab-calculator-refresh', $result);
    } catch (\Throwable $e) {
        Log::error('seo.sab-calculator-refresh', ['error' => $e->getMessage()]);
        $this->error($e->getMessage());

        return 1;
    }

    return 0;
})->purpose('Fetch rot.rocks catalog and prices, upsert local calculator data, and refresh Last update');

Artisan::command('seo:sab-calculator-catalog', function () {
    try {
        $site = SeoSite::query()
            ->where('slug', SabRenderService::SITE_SLUG)
            ->firstOrFail();
        $result = app(SabCalculatorCatalogService::class)->publish(
            $site,
            null,
            null,
            fn (string $message) => $this->line($message),
        );

        $this->info('SAB calculator catalog completed.');
        $this->line('Catalog: version='.$result['version']
            .' items='.$result['items']
            .' mutations='.$result['mutations']
            .' chunks='.$result['chunks']
            .' value_rows='.$result['value_list_rows']
            .' bytes='.$result['bytes']);
        $this->line('Catalog manifest: '.$result['manifest_path']);
        Log::info('seo.sab-calculator-catalog', $result);
    } catch (\Throwable $e) {
        Log::error('seo.sab-calculator-catalog', ['error' => $e->getMessage()]);
        $this->error($e->getMessage());

        return 1;
    }

    return 0;
})->purpose('Generate the local SAB calculator catalog without fetching rot.rocks');

Artisan::command('seo:sab-exist-count-refresh', function () {
    try {
        $site = SeoSite::query()
            ->where('slug', SabRenderService::SITE_SLUG)
            ->firstOrFail();
        $game = $site->games()
            ->where('slug', App\Services\Seo\SabSiteContext::GAME_SLUG)
            ->firstOrFail();
        $result = app(SabExistCountCatalogService::class)->publish(
            $game,
            fn (string $message) => $this->line($message),
        );

        $this->info('SAB exist count catalog completed.');
        $this->line('Rows: '.$result['rows']);
        $this->line('Generated at: '.$result['generated_at']);
        $this->line('Bytes: '.$result['bytes']);
        $this->line('Path: '.$result['path']);
        Log::info('seo.sab-exist-count-refresh', $result);
    } catch (\Throwable $e) {
        Log::error('seo.sab-exist-count-refresh', ['error' => $e->getMessage()]);
        $this->error($e->getMessage());

        return 1;
    }

    return 0;
})->purpose('Generate the local SAB exist-count data without fetching rot.rocks');

Artisan::command('seo:sab-wiki-catalog', function () {
    try {
        $site = SeoSite::query()
            ->where('slug', SabRenderService::SITE_SLUG)
            ->firstOrFail();
        $game = $site->games()
            ->where('slug', App\Services\Seo\SabSiteContext::GAME_SLUG)
            ->firstOrFail();
        $result = app(SabWikiCatalogService::class)->publish(
            $game,
            fn (string $message) => $this->line($message),
        );

        $this->info('SAB Wiki catalog completed.');
        $this->line('Rows: '.$result['rows']);
        $this->line('Generated at: '.$result['generated_at']);
        $this->line('Bytes: '.$result['bytes']);
        $this->line('Path: '.$result['path']);
        Log::info('seo.sab-wiki-catalog', $result);
    } catch (\Throwable $e) {
        Log::error('seo.sab-wiki-catalog', ['error' => $e->getMessage()]);
        $this->error($e->getMessage());

        return 1;
    }

    return 0;
})->purpose('Generate the local SAB Wiki catalog without fetching external sources');

Artisan::command('seo:sab-wiki-missing-items {--dry-run : List missing Brainrots without writing} {--timeout=30 : Fandom HTTP timeout in seconds} {--limit=0 : Stop after this many missing pages (0 = all)} {--delay-ms=250 : Pause between Fandom page requests} {--skip-catalogs : Do not rebuild calculator, wiki, or exist-count catalogs}', function () {
    $dryRun = (bool) $this->option('dry-run');
    try {
        $result = app(SabWikiMissingItemsService::class)->sync(
            $dryRun,
            max(1, (int) $this->option('timeout')),
            max(0, (int) $this->option('limit')),
            max(0, (int) $this->option('delay-ms')),
            fn (string $message) => $this->line($message),
        );
    } catch (\Throwable $e) {
        Log::error('seo.sab-wiki-missing-items', ['error' => $e->getMessage()]);
        $this->error($e->getMessage());

        return 1;
    }

    $this->info($dryRun ? 'SAB wiki missing items dry-run completed.' : 'SAB wiki missing items completed.');
    $this->line('Wiki titles: '.$result['wiki_titles']);
    $this->line('Already present: '.$result['already_present']);
    $this->line('No infobox: '.count($result['skipped_no_infobox']));
    $this->line(($dryRun ? 'Would insert: ' : 'Inserted: ').count($result['inserted']));
    foreach ($result['inserted'] as $row) {
        $this->line(sprintf(
            '- %s (%s) rarity=%s income=%s cost=%s',
            $row['name'],
            $row['slug'],
            $row['rarity'] !== '' ? $row['rarity'] : '-',
            $row['income'] ?? '-',
            $row['cost'] ?? '-',
        ));
    }
    if ($result['errors'] !== []) {
        foreach ($result['errors'] as $error) {
            $this->warn($error);
        }
    }
    Log::info('seo.sab-wiki-missing-items', [
        'dry_run' => $dryRun,
        'wiki_titles' => $result['wiki_titles'],
        'already_present' => $result['already_present'],
        'skipped_no_infobox' => $result['skipped_no_infobox'],
        'inserted' => array_column($result['inserted'], 'slug'),
        'errors' => $result['errors'],
    ]);

    if ($dryRun || (bool) $this->option('skip-catalogs') || $result['inserted'] === []) {
        return $result['errors'] === [] ? 0 : 1;
    }

    try {
        $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->firstOrFail();
        $game = $site->games()->where('slug', App\Services\Seo\SabSiteContext::GAME_SLUG)->firstOrFail();
        $calculator = app(SabCalculatorCatalogService::class)->publish(
            $site,
            $game,
            null,
            fn (string $message) => $this->line($message),
        );
        $this->line('Calculator catalog items='.$calculator['items']);
        $wiki = app(SabWikiCatalogService::class)->publish(
            $game,
            fn (string $message) => $this->line($message),
        );
        $this->line('Wiki catalog rows='.$wiki['rows']);
        $exist = app(SabExistCountCatalogService::class)->publish(
            $game,
            fn (string $message) => $this->line($message),
        );
        $this->line('Exist count rows='.$exist['rows']);
    } catch (\Throwable $e) {
        Log::error('seo.sab-wiki-missing-items.catalogs', ['error' => $e->getMessage()]);
        $this->error($e->getMessage());

        return 1;
    }

    return $result['errors'] === [] ? 0 : 1;
})->purpose('Insert Steal a Brainrot items that are on the Fandom listed category but missing locally');

Artisan::command('seo:sab-wiki-backfill {--dry-run : Preview inserts and existing-item backfills without writing} {--slug=* : Restrict sync/backfill to specific slug(s)} {--timeout=30 : Fandom HTTP timeout in seconds} {--skip-catalogs : Do not rebuild calculator, wiki, or exist-count catalogs}', function () {
    $dryRun = (bool) $this->option('dry-run');
    $onlySlugs = array_values(array_filter(array_map(
        static fn ($s): string => trim((string) $s),
        (array) $this->option('slug')
    )));

    try {
        $result = app(SabWikiMissingItemsService::class)->syncAndBackfill(
            $dryRun,
            max(5, (int) $this->option('timeout')),
            $onlySlugs,
            fn (string $message) => $this->line($message),
        );
    } catch (\Throwable $e) {
        Log::error('seo.sab-wiki-backfill', ['error' => $e->getMessage()]);
        $this->error($e->getMessage());

        return 1;
    }

    $this->info($dryRun ? 'SAB wiki backfill dry-run completed.' : 'SAB wiki backfill completed.');
    $this->line('Wiki titles queried: '.$result['wiki_titles']);
    $this->line('Inserted new items: '.count($result['inserted']).($result['inserted'] !== [] ? ' ['.implode(', ', $result['inserted']).']' : ''));
    $this->line('Updated existing items: '.$result['updated']);
    $this->line('  - base_cost backfilled: '.$result['cost_backfilled']);
    $this->line('  - base_income calibrated: '.$result['income_updated']);
    $this->line('  - obtain_method backfilled: '.$result['obtain_backfilled']);
    $this->line('  - summary backfilled: '.$result['summary_backfilled']);
    $this->line('  - description backfilled: '.$result['description_backfilled']);
    $this->line('  - wiki_trivia backfilled: '.$result['trivia_backfilled']);
    $this->line('  - images downloaded: '.$result['images_downloaded'].', linked existing: '.$result['images_linked']);
    $this->line('  - published upgraded: '.count($result['published_upgraded']));

    foreach ($result['errors'] as $err) {
        $this->warn($err);
    }

    if ($dryRun || (bool) $this->option('skip-catalogs')) {
        return $result['errors'] === [] ? 0 : 1;
    }

    $this->call('seo:sab-optimize-images');
    $this->call('seo:sab-calculator-catalog');
    $this->call('seo:sab-wiki-catalog');
    $this->call('seo:sab-exist-count-refresh');
    \App\Services\Seo\SabSitemapBuilder::forgetCache();

    return $result['errors'] === [] ? 0 : 1;
})->purpose('Insert missing Fandom Brainrots and backfill cost, income, obtainment, images, summaries, descriptions, and trivia on existing items');

Artisan::command('seo:sab-price-history-backfill {--slug=* : Item slug to backfill; omit to process all eligible items} {--all : Same as omitting --slug (kept for compatibility)} {--sleep-ms=150 : Milliseconds to wait after each price-history API request} {--limit=0 : Process only the first N slugs (0 = no limit)}', function () {
    $service = app(SabRotCalculatorSyncService::class);
    $slugs = array_values(array_filter(array_map(
        fn ($slug): string => trim((string) $slug),
        (array) $this->option('slug')
    )));

    if ($slugs === []) {
        $slugs = $service->resolveBackfillSlugs();
    }

    $limit = max(0, (int) $this->option('limit'));
    if ($limit > 0) {
        $slugs = array_slice($slugs, 0, $limit);
    }

    $sleepMs = max(0, (int) $this->option('sleep-ms'));

    try {
        $result = $service->backfillPriceHistory(
            $slugs,
            $sleepMs,
            fn (string $message) => $this->line($message),
        );
        $this->info('Written='.(int) ($result['written'] ?? 0).' skipped='.(int) ($result['skipped'] ?? 0));
        Log::info('seo.sab-price-history-backfill', [
            'written' => $result['written'] ?? 0,
            'skipped' => $result['skipped'] ?? 0,
            'item_count' => count($result['items'] ?? []),
        ]);
    } catch (\Throwable $e) {
        Log::error('seo.sab-price-history-backfill', ['error' => $e->getMessage()]);
        $this->error($e->getMessage());

        return 1;
    }

    return 0;
})->purpose('Backfill rot.rocks price-history points into sab-price-history JSON files');

Artisan::command('seo:sab-geoflow-sync {--dry-run} {--files-only} {--tables-only}', function () {
    $files = app(SabGeoflowFileSyncService::class);
    if (! $this->option('files-only')) {
        $export = $files->runExport((bool) $this->option('dry-run'));
        $this->line($export['output'] !== '' ? $export['output'] : 'GEOFlow export finished.');
        if (! $export['ok']) {
            return 1;
        }
    }
    if (! $this->option('tables-only')) {
        if ($this->option('dry-run') && $this->option('files-only')) {
            $this->info('dry-run: file checksum compare only.');
        }
        foreach ($files->syncFiles((bool) $this->option('dry-run')) as $row) {
            $this->line($row['status'].' '.$row['destination']);
        }
    }

    return 0;
})->purpose('Upsert GEOFlow SAB tables (read-only source) and checksum-copy support JSON files');

Artisan::command('seo:sab-news-upsert {path : Path to news article JSON payload} {--dry-run : Validate payload without writing to database} {--skip-wiki-catalog : Skip regenerating sab-wiki-catalog.json} {--push : Push news payload to remote internal news sync endpoint} {--push-url= : Override remote news sync URL} {--push-token= : Override remote Bearer token}', function () {
    $rawPath = trim((string) $this->argument('path'));
    $resolvedPath = str_starts_with($rawPath, '/') ? $rawPath : base_path($rawPath);
    if (! File::isFile($resolvedPath) || ! is_readable($resolvedPath)) {
        $this->error('News JSON file not readable: '.$resolvedPath);

        return 1;
    }

    $decoded = json_decode((string) File::get($resolvedPath), true);
    if (! is_array($decoded)) {
        $this->error('Invalid JSON in file: '.$resolvedPath);

        return 1;
    }

    $slug = Str::slug((string) ($decoded['slug'] ?? ''));
    $title = trim((string) ($decoded['title'] ?? ''));
    $locale = trim((string) ($decoded['locale'] ?? SabRenderService::DEFAULT_LOCALE));
    $status = trim((string) ($decoded['status'] ?? 'published'));
    if ($slug === '' || $title === '' || ! in_array($status, ['draft', 'published'], true)) {
        $this->error('Payload requires valid non-empty slug, title, and status (draft|published).');

        return 1;
    }

    $type = (int) ($decoded['type'] ?? SeoNewsArticle::TYPE_NEWS);
    if (! in_array($type, [SeoNewsArticle::TYPE_STATIC_PAGE, SeoNewsArticle::TYPE_NEWS], true)) {
        $this->error('Invalid article type: '.$type);

        return 1;
    }

    $isSystemLog = (bool) ($decoded['is_system_log'] ?? false);
    $sanitizer = app(HtmlSanitizerService::class);
    $rawBody = (string) ($decoded['body_html'] ?? '');
    $sanitizedBody = $isSystemLog
        ? $sanitizer->sanitize($rawBody, HtmlSanitizerService::PROFILE_SYSTEM_LOG)
        : $sanitizer->sanitize($rawBody);

    if (trim($rawBody) !== '' && trim($sanitizedBody) === '') {
        $this->error('Sanitized body_html became empty.');

        return 1;
    }

    $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->firstOrFail();
    $publishedAt = ! empty($decoded['published_at'])
        ? Carbon::parse((string) $decoded['published_at'], 'UTC')
        : now('UTC');

    $attributes = [
        'type' => $type,
        'title' => $title,
        'excerpt' => trim((string) ($decoded['excerpt'] ?? '')),
        'cover_image_url' => trim((string) ($decoded['cover_image_url'] ?? '')),
        'body_html' => $sanitizedBody,
        'status' => $status,
        'published_at' => $publishedAt,
        'meta_title' => trim((string) ($decoded['meta_title'] ?? '')),
        'meta_description' => trim((string) ($decoded['meta_description'] ?? '')),
        'sort_order' => (int) ($decoded['sort_order'] ?? 10),
        'is_system_log' => $isSystemLog,
    ];

    if ((bool) $this->option('dry-run')) {
        $this->info('Dry-run OK for slug='.$slug.' (locale='.$locale.', sanitized_bytes='.strlen($sanitizedBody).').');

        return 0;
    }

    $article = SeoNewsArticle::query()->updateOrCreate(
        [
            'seo_site_id' => $site->id,
            'locale' => $locale,
            'slug' => $slug,
        ],
        $attributes,
    );

    SabSitemapBuilder::forgetCache();
    Cache::forget('sab:wiki:published_news:v1:'.$site->id);

    if (! (bool) $this->option('skip-wiki-catalog')) {
        $this->call('seo:sab-wiki-catalog');
    }

    $this->info(sprintf(
        'Upserted news article id=%d slug=%s status=%s sort_order=%d.',
        $article->id,
        $article->slug,
        $article->status,
        (int) $article->sort_order,
    ));

    if ((bool) $this->option('push')) {
        $configuredPushUrl = trim((string) ($this->option('push-url') ?: config('sab.news_push_url', '')));
        if ($configuredPushUrl === '') {
            $abuseUrl = trim((string) config('sab.admin_abuse_push_url', ''));
            if ($abuseUrl !== '' && str_contains($abuseUrl, '/api/internal/admin-abuse/sync')) {
                $configuredPushUrl = str_replace('/api/internal/admin-abuse/sync', '/api/internal/news/sync', $abuseUrl);
            }
        }
        $pushToken = trim((string) ($this->option('push-token') ?: config('sab.admin_abuse_sync_token', '')));
        if ($configuredPushUrl === '' || $pushToken === '') {
            $this->error('Missing push URL or token. Configure SAB_NEWS_PUSH_URL / SAB_ADMIN_ABUSE_SYNC_TOKEN or pass --push-url / --push-token.');

            return 1;
        }

        try {
            $response = Http::acceptJson()
                ->withToken($pushToken)
                ->withUserAgent('Mozilla/5.0 (compatible; SABExistCountNewsSync/1.0)')
                ->withOptions(['version' => 1.1])
                ->timeout(25)
                ->post($configuredPushUrl, $decoded);
        } catch (\Throwable $e) {
            $this->error('Remote news push failed: '.$e->getMessage());

            return 1;
        }

        if (! $response->successful()) {
            $snippet = mb_substr(trim(strip_tags($response->body())), 0, 220);
            $this->error('Remote news push rejected (HTTP '.$response->status().'): '.$snippet);

            return 1;
        }

        $remoteJson = $response->json();
        $this->info(sprintf(
            'Pushed news article to %s (HTTP %d, remote_id=%s).',
            $configuredPushUrl,
            $response->status(),
            is_array($remoteJson) ? (string) ($remoteJson['id'] ?? '?') : '?',
        ));
    }

    return 0;
})->purpose('Idempotently upsert a SAB news article from a JSON file and bust sitemap/wiki caches');

Artisan::command('seo:sab-email-stats', function () {
    $stats = app(SabEmailSubscriptionStore::class)->stats();
    $this->info('SAB Email Subscribers (JSON Store)');
    $this->line('total='.$stats['total'].' active='.$stats['active'].' unsubscribed='.$stats['unsubscribed']);
    foreach ($stats['by_topic'] as $topic => $count) {
        $this->line('  topic['.$topic.']='.$count);
    }

    return 0;
})->purpose('Show SAB email subscriber counts by status and topic from the JSON ledger');

Artisan::command(
    'seo:sab-email-send {topic : admin_abuse, codes_news, or values_digest} {--campaign=} {--subject=} {--headline=} {--intro=} {--cta-url=} {--cta-label=} {--news-slug=} {--auto-window-minutes=0} {--limit=0} {--dry-run}',
    function () {
        try {
            $result = app(SabEmailBroadcastService::class)->sendTopicBroadcast(
                (string) $this->argument('topic'),
                [
                    'campaign' => (string) ($this->option('campaign') ?? ''),
                    'subject' => (string) ($this->option('subject') ?? ''),
                    'headline' => (string) ($this->option('headline') ?? ''),
                    'intro' => (string) ($this->option('intro') ?? ''),
                    'cta_url' => (string) ($this->option('cta-url') ?? ''),
                    'cta_label' => (string) ($this->option('cta-label') ?? ''),
                    'news_slug' => (string) ($this->option('news-slug') ?? ''),
                    'auto_window_minutes' => (int) ($this->option('auto-window-minutes') ?? 0),
                    'limit' => (int) ($this->option('limit') ?? 0),
                    'dry_run' => (bool) $this->option('dry-run'),
                ],
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return 1;
        }

        if ($result['skipped_reason'] !== null) {
            $this->line('Skipped: '.$result['skipped_reason']);

            return 0;
        }

        $this->info(sprintf(
            '%s topic=%s campaign=%s matched=%d sent=%d skipped_duplicate=%d failed=%d',
            $result['dry_run'] ? '[DRY-RUN] SAB broadcast' : 'SAB broadcast completed:',
            $result['topic'],
            $result['campaign_key'],
            $result['matched_subscribers'],
            $result['sent'],
            $result['skipped_duplicate'],
            $result['failed'],
        ));

        return $result['failed'] > 0 && $result['sent'] === 0 ? 1 : 0;
    }
)->purpose('Send idempotent topic email alerts to confirmed SAB subscribers via Resend');

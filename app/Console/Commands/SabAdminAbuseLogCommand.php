<?php

namespace App\Console\Commands;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Services\Seo\SabAdminAbuseAutoCollectorService;
use App\Services\Seo\SabSitemapBuilder;
use App\Services\Seo\SabSiteContext;
use App\Services\Seo\SabWikiAdminAbuseScheduleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SabAdminAbuseLogCommand extends Command
{
    protected $signature = 'seo:sab-admin-abuse-log
        {--sync-schedule : Refresh stored Admin Abuse / Taco Tuesday schedule from Fandom}
        {--auto-collect : Auto-sync schedule and latest Fandom Updates without overwriting manual entries}
        {--dry-run : Run auto-collection without writing changes}
        {--id= : Optional entry ID (defaults to date + slugified title)}
        {--date= : Window date YYYY-MM-DD (defaults to today in America/New_York)}
        {--type=saturday : Window type (saturday|taco_tuesday|holiday_special|code_drop)}
        {--badge= : Short badge label}
        {--title= : Window update title (required to append/update an entry)}
        {--luck= : Highlight tag such as "40x Luck" or "Limited Cap"}
        {--summary= : Short 1-2 sentence summary}
        {--highlight=* : Bullet highlight (repeatable)}
        {--items= : Comma-separated featured item slugs}
        {--codes= : Semicolon-separated codes in CODE:note format}
        {--news-slug= : Optional related /news/{slug}}
        {--path= : Optional override path for admin-abuse-updates.json}';

    protected $description = 'Append or update a /wiki/admin-abuse window update log entry and optionally refresh the schedule';

    private const ALLOWED_TYPES = ['saturday', 'taco_tuesday', 'holiday_special', 'code_drop'];

    public function handle(
        SabWikiAdminAbuseScheduleService $scheduleService,
        SabAdminAbuseAutoCollectorService $autoCollector,
    ): int {
        $autoCollect = (bool) $this->option('auto-collect');
        $dryRun = (bool) $this->option('dry-run');
        $syncSchedule = (bool) $this->option('sync-schedule');
        $title = trim((string) $this->option('title'));

        if (! $autoCollect && ! $syncSchedule && $title === '') {
            $this->error('Provide --auto-collect, --sync-schedule, or --title to add/update an entry.');

            return self::INVALID;
        }

        if ($autoCollect) {
            $game = SeoGame::query()->where('slug', SabSiteContext::GAME_SLUG)->first();
            if (! $game) {
                $this->error('Game record not found: '.SabSiteContext::GAME_SLUG);

                return self::FAILURE;
            }
            $overridePath = trim((string) $this->option('path'));
            $result = $autoCollector->collect($game, $overridePath !== '' ? $overridePath : null, $dryRun);
            $this->info(
                'Auto-collect complete (dry_run='.($result['dry_run'] ? 'yes' : 'no')
                .', schedule_changed='.($result['schedule_changed'] ? 'yes' : 'no')
                .', entries_changed='.($result['entries_changed'] ? 'yes' : 'no')
                .', items='.count($result['added_or_updated']).').'
            );
            if ($result['added_or_updated'] !== []) {
                $this->info('Updated entries: '.implode(', ', $result['added_or_updated']));
            }
            if ($result['errors'] !== []) {
                $this->warn('Collector warnings: '.implode('; ', $result['errors']));
            }

            return self::SUCCESS;
        }

        if ($syncSchedule) {
            $game = SeoGame::query()->where('slug', SabSiteContext::GAME_SLUG)->first();
            if (! $game) {
                $this->error('Game record not found: '.SabSiteContext::GAME_SLUG);

                return self::FAILURE;
            }
            $result = $scheduleService->sync($game);
            $this->info('Schedule refreshed (changed='.($result['changed'] ? 'yes' : 'no').').');
            if ($result['errors'] !== []) {
                $this->warn('Schedule warnings: '.implode('; ', $result['errors']));
            }
        }

        if ($title !== '') {
            $status = $this->upsertEntry($title);
            if ($status !== self::SUCCESS) {
                return $status;
            }
        }

        SabSitemapBuilder::forgetCache();

        return self::SUCCESS;
    }

    private function upsertEntry(string $title): int
    {
        $type = strtolower(trim((string) $this->option('type')));
        if (! in_array($type, self::ALLOWED_TYPES, true)) {
            $this->error('Invalid --type. Allowed: '.implode(', ', self::ALLOWED_TYPES));

            return self::INVALID;
        }

        $date = trim((string) $this->option('date'));
        if ($date === '') {
            $date = now(SabWikiAdminAbuseScheduleService::TIMEZONE)->toDateString();
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $this->error('Invalid --date format. Expected YYYY-MM-DD.');

            return self::INVALID;
        }

        $overridePath = trim((string) $this->option('path'));
        $path = $overridePath !== '' ? $overridePath : resource_path('seo/sab/admin-abuse-updates.json');
        $data = [
            'verified_at' => $date,
            'special_window' => null,
            'entries' => [],
        ];
        if (File::isFile($path)) {
            $decoded = json_decode(File::get($path), true);
            if (is_array($decoded)) {
                $data = array_merge($data, $decoded);
            }
        }

        $id = trim((string) $this->option('id'));
        if ($id === '') {
            $id = $date.'-'.Str::limit(Str::slug($title), 48, '');
        }

        $itemSlugs = array_values(array_unique(array_filter(array_map(
            static fn (string $slug): string => trim($slug),
            explode(',', (string) $this->option('items'))
        ))));
        $this->warnUnknownItemSlugs($itemSlugs);

        $codes = $this->parseCodes((string) $this->option('codes'));
        $highlights = array_values(array_filter(array_map(
            static fn ($h): string => trim((string) $h),
            (array) $this->option('highlight')
        )));

        $badge = trim((string) $this->option('badge'));
        if ($badge === '') {
            $badge = match ($type) {
                'taco_tuesday' => 'Taco Tuesday',
                'holiday_special' => 'Special Window',
                'code_drop' => 'Code Drop',
                default => 'Saturday Window',
            };
        }

        $entry = [
            'id' => $id,
            'date' => $date,
            'window_type' => $type,
            'badge' => $badge,
            'luck_multiplier' => trim((string) $this->option('luck')),
            'title' => $title,
            'summary' => trim((string) $this->option('summary')),
            'highlights' => $highlights,
            'featured_item_slugs' => $itemSlugs,
            'codes_dropped' => $codes,
            'news_slug' => trim((string) $this->option('news-slug')),
        ];

        $entries = is_array($data['entries'] ?? null) ? array_values($data['entries']) : [];
        $replaced = false;
        foreach ($entries as $idx => $existing) {
            if (is_array($existing) && ($existing['id'] ?? '') === $id) {
                $entries[$idx] = $entry;
                $replaced = true;
                break;
            }
        }
        if (! $replaced) {
            array_unshift($entries, $entry);
        }

        $data['verified_at'] = $date;
        $data['entries'] = $entries;

        File::ensureDirectoryExists(dirname($path));
        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            $this->error('Failed to encode JSON.');

            return self::FAILURE;
        }
        File::put($path, $encoded."\n");
        $this->info(($replaced ? 'Updated' : 'Prepended').' entry "'.$id.'" in '.$path);

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $slugs
     */
    private function warnUnknownItemSlugs(array $slugs): void
    {
        if ($slugs === [] || ! Schema::hasTable('seo_items')) {
            return;
        }
        $existing = SeoItem::query()->whereIn('slug', $slugs)->pluck('slug')->all();
        $missing = array_values(array_diff($slugs, $existing));
        if ($missing !== []) {
            $this->warn('Item slugs not found in seo_items: '.implode(', ', $missing));
        }
    }

    /**
     * @return list<array{code: string, note: string}>
     */
    private function parseCodes(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $out = [];
        foreach (explode(';', $raw) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (str_contains($part, ':')) {
                [$code, $note] = explode(':', $part, 2);
                $out[] = ['code' => trim($code), 'note' => trim($note)];
            } else {
                $out[] = ['code' => $part, 'note' => ''];
            }
        }

        return $out;
    }
}

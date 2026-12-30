<?php

namespace App\Console\Commands;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Services\Seo\SabAdminAbuseAutoCollectorService;
use App\Services\Seo\SabSitemapBuilder;
use App\Services\Seo\SabSiteContext;
use App\Services\Seo\SabWikiAdminAbuseScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SabAdminAbuseLogCommand extends Command
{
    protected $signature = 'seo:sab-admin-abuse-log
        {--sync-schedule : Refresh stored Admin Abuse / Taco Tuesday schedule from Fandom}
        {--auto-collect : Auto-sync schedule and latest Fandom Updates without overwriting manual entries}
        {--apply-snapshot : Import schedule_snapshot from admin-abuse-updates.json (or --path) into seo_games offline}
        {--from-json= : Import schedule JSON file (schedule_snapshot wrapper or direct schedule object) into seo_games offline}
        {--set-admin-abuse= : Manually set Saturday Admin Abuse (ISO datetime e.g. 2027-01-02T15:00:00-05:00 or Weekday@HH:MM)}
        {--set-taco-tuesday= : Manually set Taco Tuesday (ISO datetime e.g. 2026-12-29T18:00:00-05:00 or Weekday@HH:MM)}
        {--clear-manual : Clear manual.admin_abuse and manual.taco_tuesday overrides in seo_games}
        {--push : Push admin-abuse-updates.json (including schedule_snapshot) to SAB_ADMIN_ABUSE_PUSH_URL}
        {--push-url= : Override remote sync endpoint URL}
        {--push-token= : Override Bearer token for remote sync}
        {--dry-run : Preview changes without writing}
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

    private const ALLOWED_WEEKDAYS = [
        'monday' => 'Monday',
        'tuesday' => 'Tuesday',
        'wednesday' => 'Wednesday',
        'thursday' => 'Thursday',
        'friday' => 'Friday',
        'saturday' => 'Saturday',
        'sunday' => 'Sunday',
    ];

    public function handle(
        SabWikiAdminAbuseScheduleService $scheduleService,
        SabAdminAbuseAutoCollectorService $autoCollector,
    ): int {
        $autoCollect = (bool) $this->option('auto-collect');
        $dryRun = (bool) $this->option('dry-run');
        $syncSchedule = (bool) $this->option('sync-schedule');
        $applySnapshot = (bool) $this->option('apply-snapshot');
        $fromJson = trim((string) $this->option('from-json'));
        $setAdminAbuse = trim((string) $this->option('set-admin-abuse'));
        $setTacoTuesday = trim((string) $this->option('set-taco-tuesday'));
        $clearManual = (bool) $this->option('clear-manual');
        $push = (bool) $this->option('push');
        $title = trim((string) $this->option('title'));

        if (! $autoCollect
            && ! $syncSchedule
            && ! $applySnapshot
            && $fromJson === ''
            && $setAdminAbuse === ''
            && $setTacoTuesday === ''
            && ! $clearManual
            && ! $push
            && $title === '') {
            $this->error('Provide --auto-collect, --sync-schedule, --apply-snapshot, --from-json, --set-admin-abuse, --set-taco-tuesday, --clear-manual, --push, or --title.');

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
                .', snapshot_changed='.($result['snapshot_changed'] ? 'yes' : 'no')
                .', entries_changed='.($result['entries_changed'] ? 'yes' : 'no')
                .', items='.count($result['added_or_updated']).').'
            );
            if ($result['added_or_updated'] !== []) {
                $this->info('Updated entries: '.implode(', ', $result['added_or_updated']));
            }
            if ($result['errors'] !== []) {
                $this->warn('Collector warnings: '.implode('; ', $result['errors']));
            }

            if ($push && ! $dryRun) {
                return $this->pushSnapshot($overridePath !== '' ? $overridePath : resource_path('seo/sab/admin-abuse-updates.json'));
            }

            return self::SUCCESS;
        }

        if ($clearManual || $applySnapshot || $fromJson !== '' || $setAdminAbuse !== '' || $setTacoTuesday !== '') {
            $game = SeoGame::query()->where('slug', SabSiteContext::GAME_SLUG)->first();
            if (! $game) {
                $this->error('Game record not found: '.SabSiteContext::GAME_SLUG);

                return self::FAILURE;
            }

            if ($clearManual) {
                $this->clearManualOverrides($game, $dryRun);
            }

            if ($applySnapshot || $fromJson !== '') {
                $overridePath = trim((string) $this->option('path'));
                $sourcePath = $fromJson !== ''
                    ? $fromJson
                    : ($overridePath !== '' ? $overridePath : resource_path('seo/sab/admin-abuse-updates.json'));
                $status = $this->applyScheduleSnapshot($game, $sourcePath, $clearManual, $dryRun);
                if ($status !== self::SUCCESS) {
                    return $status;
                }
            }

            if ($setAdminAbuse !== '' || $setTacoTuesday !== '') {
                $status = $this->applyManualEvents($game, $setAdminAbuse, $setTacoTuesday, $dryRun);
                if ($status !== self::SUCCESS) {
                    return $status;
                }
            }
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

        if ($push && ! $dryRun) {
            $overridePath = trim((string) $this->option('path'));

            return $this->pushSnapshot($overridePath !== '' ? $overridePath : resource_path('seo/sab/admin-abuse-updates.json'));
        }

        return self::SUCCESS;
    }

    private function pushSnapshot(string $sourcePath): int
    {
        $url = trim((string) ($this->option('push-url') ?: config('sab.admin_abuse_push_url', '')));
        $token = trim((string) ($this->option('push-token') ?: config('sab.admin_abuse_sync_token', '')));
        if ($url === '' || $token === '') {
            $this->error('Missing push URL or token. Configure SAB_ADMIN_ABUSE_PUSH_URL / SAB_ADMIN_ABUSE_SYNC_TOKEN or pass --push-url / --push-token.');

            return self::INVALID;
        }

        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            $this->error('Snapshot file not readable: '.$sourcePath);

            return self::FAILURE;
        }

        $payload = json_decode((string) File::get($sourcePath), true);
        if (! is_array($payload)) {
            $this->error('Invalid JSON in snapshot file: '.$sourcePath);

            return self::FAILURE;
        }

        try {
            $response = Http::acceptJson()
                ->withToken($token)
                ->withUserAgent('Mozilla/5.0 (compatible; SABExistCountAdminAbuseSync/1.0)')
                ->withOptions(['version' => 1.1])
                ->timeout(20)
                ->post($url, $payload);
        } catch (\Throwable $e) {
            $this->error('Push failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $response->successful()) {
            $snippet = mb_substr(trim(strip_tags($response->body())), 0, 200);
            $this->error('Push rejected (HTTP '.$response->status().'): '.$snippet);

            return self::FAILURE;
        }

        $this->info('Pushed admin-abuse snapshot to '.$url.' (HTTP '.$response->status().').');

        return self::SUCCESS;
    }

    private function clearManualOverrides(SeoGame $game, bool $dryRun): void
    {
        $settings = is_array($game->settings_json) ? $game->settings_json : [];
        $schedule = is_array($settings['sab_wiki']['admin_abuse'] ?? null)
            ? $settings['sab_wiki']['admin_abuse']
            : [];

        unset($schedule['manual'], $schedule['manual_confirmed'], $schedule['confirmed'], $schedule['manual_override']);
        $settings['sab_wiki']['admin_abuse'] = $schedule;

        if (! $dryRun) {
            $game->forceFill(['settings_json' => $settings])->save();
        }
        $this->info('Cleared manual schedule overrides (dry_run='.($dryRun ? 'yes' : 'no').').');
    }

    private function applyScheduleSnapshot(SeoGame $game, string $sourcePath, bool $manualCleared, bool $dryRun): int
    {
        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            $this->error('Schedule snapshot file not readable: '.$sourcePath);

            return self::FAILURE;
        }

        $decoded = json_decode((string) File::get($sourcePath), true);
        if (! is_array($decoded)) {
            $this->error('Invalid JSON in schedule snapshot file: '.$sourcePath);

            return self::FAILURE;
        }

        $snapshot = is_array($decoded['schedule_snapshot'] ?? null)
            ? $decoded['schedule_snapshot']
            : $decoded;

        if (! is_array($snapshot['admin_abuse'] ?? null) && ! is_array($snapshot['taco_tuesday'] ?? null)) {
            $this->error('Snapshot missing admin_abuse and taco_tuesday objects: '.$sourcePath);

            return self::FAILURE;
        }

        $settings = is_array($game->settings_json) ? $game->settings_json : [];
        $existing = is_array($settings['sab_wiki']['admin_abuse'] ?? null)
            ? $settings['sab_wiki']['admin_abuse']
            : [];

        $merged = array_merge($existing, $snapshot);
        $merged['last_error'] = null;
        if (! $manualCleared && is_array($existing['manual'] ?? null)) {
            $merged['manual'] = $existing['manual'];
        }
        if ($manualCleared) {
            unset($merged['manual'], $merged['manual_confirmed'], $merged['confirmed'], $merged['manual_override']);
        }

        $settings['sab_wiki']['admin_abuse'] = $merged;
        if (! $dryRun) {
            $game->forceFill(['settings_json' => $settings])->save();
        }
        $this->info('Applied schedule snapshot from '.$sourcePath.' (dry_run='.($dryRun ? 'yes' : 'no').').');

        return self::SUCCESS;
    }

    private function applyManualEvents(SeoGame $game, string $adminAbuseRaw, string $tacoTuesdayRaw, bool $dryRun): int
    {
        $settings = is_array($game->settings_json) ? $game->settings_json : [];
        $schedule = is_array($settings['sab_wiki']['admin_abuse'] ?? null)
            ? $settings['sab_wiki']['admin_abuse']
            : [];
        $manual = is_array($schedule['manual'] ?? null) ? $schedule['manual'] : [];
        $now = CarbonImmutable::now(SabWikiAdminAbuseScheduleService::TIMEZONE);

        $inputs = [
            'admin_abuse' => ['raw' => $adminAbuseRaw, 'min' => 30, 'max' => 45],
            'taco_tuesday' => ['raw' => $tacoTuesdayRaw, 'min' => 30, 'max' => 60],
        ];

        foreach ($inputs as $key => $spec) {
            if ($spec['raw'] === '') {
                continue;
            }
            $parsed = $this->parseManualScheduleValue($spec['raw'], $now);
            if ($parsed === null) {
                $this->error('Invalid value for --set-'.str_replace('_', '-', $key).': '.$spec['raw'].'. Use ISO datetime or Weekday@HH:MM.');

                return self::INVALID;
            }

            $existingEvent = is_array($schedule[$key] ?? null) ? $schedule[$key] : [];
            $event = [
                'weekday' => $parsed['weekday'],
                'time' => $parsed['time'],
                'timezone' => SabWikiAdminAbuseScheduleService::TIMEZONE,
                'next_event_at' => $parsed['next_event_at']->toIso8601String(),
                'duration_min_minutes' => (int) ($existingEvent['duration_min_minutes'] ?? $spec['min']),
                'duration_max_minutes' => (int) ($existingEvent['duration_max_minutes'] ?? $spec['max']),
                'status' => 'confirmed',
                'source' => 'manual',
                'manual' => true,
            ];
            if (is_array($existingEvent['mechanics'] ?? null)) {
                $event['mechanics'] = $existingEvent['mechanics'];
            }

            $manual[$key] = $event;
            $schedule[$key] = $event;
        }

        $schedule['manual'] = $manual;
        $schedule['status'] = 'confirmed';
        $schedule['confidence'] = 'manual';
        $schedule['timezone'] = SabWikiAdminAbuseScheduleService::TIMEZONE;
        $schedule['source_checked_at'] = CarbonImmutable::now('UTC')->toIso8601String();
        $schedule['last_error'] = null;
        $settings['sab_wiki']['admin_abuse'] = $schedule;

        if (! $dryRun) {
            $game->forceFill(['settings_json' => $settings])->save();
        }
        $this->info('Updated manual schedule overrides (dry_run='.($dryRun ? 'yes' : 'no').').');

        return self::SUCCESS;
    }

    /**
     * @return array{weekday: string, time: string, next_event_at: CarbonImmutable}|null
     */
    private function parseManualScheduleValue(string $raw, CarbonImmutable $now): ?array
    {
        $raw = trim($raw);
        if (preg_match('/^([A-Za-z]+)@(\d{1,2}):(\d{2})$/', $raw, $m) === 1) {
            $weekday = self::ALLOWED_WEEKDAYS[strtolower($m[1])] ?? null;
            $hour = (int) $m[2];
            $minute = (int) $m[3];
            if ($weekday === null || $hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
                return null;
            }
            $time = sprintf('%02d:%02d', $hour, $minute);
            $candidate = $now->setTime($hour, $minute, 0);
            if ($candidate->format('l') !== $weekday || $candidate->lessThanOrEqualTo($now)) {
                $candidate = $now->next($weekday)->setTime($hour, $minute, 0);
            }

            return [
                'weekday' => $weekday,
                'time' => $time,
                'next_event_at' => $candidate,
            ];
        }

        try {
            $dt = CarbonImmutable::parse($raw, SabWikiAdminAbuseScheduleService::TIMEZONE)
                ->setTimezone(SabWikiAdminAbuseScheduleService::TIMEZONE);
        } catch (\Throwable) {
            return null;
        }

        return [
            'weekday' => $dt->format('l'),
            'time' => $dt->format('H:i'),
            'next_event_at' => $dt,
        ];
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

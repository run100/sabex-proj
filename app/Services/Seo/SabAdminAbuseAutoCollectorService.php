<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Automatically refreshes the Admin Abuse / Taco Tuesday schedule and extracts
 * new Update sections from Fandom's Updates page without overwriting manual
 * curated entries in admin-abuse-updates.json.
 */
final class SabAdminAbuseAutoCollectorService
{
    private const UPDATES_API = 'https://stealabrainrot.fandom.com/api.php';

    private const MAX_SECTIONS = 3;

    private const FORBIDDEN_REGEX = '/taco cannon|fat sammy|tipi topi taco|update-64|every saturday/i';

    public function __construct(
        private readonly SabWikiAdminAbuseScheduleService $scheduleService,
        private readonly ?SabFandomHttpClient $fandomHttp = null,
    ) {}

    /**
     * @return array{
     *     dry_run: bool,
     *     schedule_changed: bool,
     *     snapshot_changed: bool,
     *     entries_changed: bool,
     *     added_or_updated: list<string>,
     *     errors: list<string>,
     *     path: string
     * }
     */
    public function collect(
        SeoGame $game,
        ?string $updatesPath = null,
        bool $dryRun = false,
        int $timeoutSeconds = 30,
    ): array {
        $timeoutSeconds = max(5, min(120, $timeoutSeconds));
        $path = $updatesPath && trim($updatesPath) !== ''
            ? trim($updatesPath)
            : resource_path('seo/sab/admin-abuse-updates.json');

        $errors = [];
        $scheduleResult = $this->scheduleService->sync($game, $dryRun, false, $timeoutSeconds);
        $errors = array_merge($errors, $scheduleResult['errors']);

        $wikitext = '';
        try {
            $client = $this->fandomHttp ?? app(SabFandomHttpClient::class);
            $response = $client->getJson(
                self::UPDATES_API,
                [
                    'action' => 'parse',
                    'page' => 'Updates',
                    'prop' => 'wikitext',
                    'format' => 'json',
                    'formatversion' => 2,
                ],
                $timeoutSeconds,
                [],
                2,
                500,
            );
            if (! $response->successful()) {
                throw new \RuntimeException('HTTP '.$response->status());
            }
            $wikitext = $this->extractWikitext($response->json());
        } catch (\Throwable $e) {
            $errors[] = 'Updates page: '.$e->getMessage();
            Log::warning('SAB Admin Abuse auto-collector failed to fetch Updates wiki page', [
                'error' => $e->getMessage(),
            ]);
        }

        $existingPayload = $this->loadPayload($path);
        $entries = is_array($existingPayload['entries'] ?? null)
            ? array_values($existingPayload['entries'])
            : [];
        $manualUpdateNumbers = $this->manualCoveredUpdateNumbers($entries);
        $itemLookup = $this->buildItemLookup($game);
        $parsedEntries = $wikitext !== ''
            ? $this->parseUpdateEntries($wikitext, $itemLookup)
            : [];

        $addedOrUpdated = [];
        foreach (array_reverse($parsedEntries) as $candidate) {
            $updateNum = (int) ($candidate['_update_num'] ?? 0);
            unset($candidate['_update_num']);
            if ($updateNum > 0 && isset($manualUpdateNumbers[$updateNum])) {
                continue;
            }

            $id = (string) $candidate['id'];
            $hash = (string) $candidate['source_hash'];
            $matchedIdx = null;
            foreach ($entries as $idx => $existing) {
                if (is_array($existing) && ($existing['id'] ?? '') === $id) {
                    $matchedIdx = $idx;
                    break;
                }
            }

            if ($matchedIdx !== null) {
                $existing = $entries[$matchedIdx];
                if (($existing['source'] ?? 'manual') !== 'auto_fandom') {
                    continue;
                }
                if (($existing['source_hash'] ?? '') === $hash) {
                    continue;
                }
                $entries[$matchedIdx] = $candidate;
                $addedOrUpdated[] = $id;
            } else {
                array_unshift($entries, $candidate);
                $addedOrUpdated[] = $id;
            }
        }

        $entriesChanged = $addedOrUpdated !== [];
        $snapshot = null;
        if ($scheduleResult['errors'] === [] && is_array($scheduleResult['data'] ?? null) && $scheduleResult['data'] !== []) {
            $snapshot = $scheduleResult['data'];
            $snapshot['last_error'] = null;
        }
        $snapshotChanged = $snapshot !== null && (($existingPayload['schedule_snapshot'] ?? null) !== $snapshot);

        if (($entriesChanged || $snapshotChanged) && ! $dryRun) {
            $existingPayload['verified_at'] = CarbonImmutable::now(SabWikiAdminAbuseScheduleService::TIMEZONE)->toDateString();
            if ($snapshot !== null) {
                $existingPayload['schedule_snapshot'] = $snapshot;
            }
            $existingPayload['entries'] = $entries;
            File::ensureDirectoryExists(dirname($path));
            $encoded = json_encode($existingPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                throw new \RuntimeException('Failed to encode admin-abuse-updates.json.');
            }
            File::put($path, $encoded."\n");
            SabSitemapBuilder::forgetCache();
        }

        return [
            'dry_run' => $dryRun,
            'schedule_changed' => (bool) $scheduleResult['changed'],
            'snapshot_changed' => $snapshotChanged,
            'entries_changed' => $entriesChanged,
            'added_or_updated' => $addedOrUpdated,
            'errors' => $errors,
            'path' => $path,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return array<int, true>
     */
    private function manualCoveredUpdateNumbers(array $entries): array
    {
        $covered = [];
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            if (($entry['source'] ?? 'manual') === 'auto_fandom') {
                continue;
            }
            $haystack = ($entry['id'] ?? '').' '.($entry['badge'] ?? '').' '.($entry['title'] ?? '');
            if (preg_match_all('/\bupdate[\s_-]*(\d+)\b/i', $haystack, $matches)) {
                foreach ($matches[1] as $num) {
                    $covered[(int) $num] = true;
                }
            }
        }

        return $covered;
    }

    /**
     * @param  array<string, string>  $itemLookup
     * @return list<array<string, mixed>>
     */
    private function parseUpdateEntries(string $wikitext, array $itemLookup): array
    {
        $pattern = '/^(={2,4})\s*([^=\n]*\bUpdate\s+(\d+)\b[^=\n]*)\1\s*$/imu';
        if (! preg_match_all($pattern, $wikitext, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $total = count($matches[0]);
        $results = [];
        $todayStr = CarbonImmutable::now(SabWikiAdminAbuseScheduleService::TIMEZONE)->toDateString();

        for ($i = 0; $i < min($total, self::MAX_SECTIONS); $i++) {
            $headingRaw = $this->cleanWikiText((string) $matches[2][$i][0]);
            $updateNum = (int) $matches[3][$i][0];
            $bodyStart = $matches[0][$i][1] + strlen($matches[0][$i][0]);
            $bodyEnd = ($i + 1 < $total) ? $matches[0][$i + 1][1] : strlen($wikitext);
            $sectionBody = substr($wikitext, $bodyStart, max(0, $bodyEnd - $bodyStart));

            $date = $this->extractDate($sectionBody.' '.$headingRaw) ?? $todayStr;
            $luck = '';
            if (preg_match('/\b(\d{1,3}x)\s*Luck\b/iu', $sectionBody, $lm)) {
                $luck = $lm[1].' Luck';
            }

            $highlights = [];
            if (preg_match_all('/^\*+\s*(.+)$/m', $sectionBody, $bm)) {
                foreach ($bm[1] as $bullet) {
                    $clean = Str::limit($this->cleanWikiText($bullet), 180, '…');
                    if ($clean === '' || preg_match(self::FORBIDDEN_REGEX, $clean) === 1) {
                        continue;
                    }
                    $highlights[] = $clean;
                    if (count($highlights) >= 3) {
                        break;
                    }
                }
            }

            $featuredSlugs = $this->matchItemSlugs($sectionBody, $itemLookup);
            $summary = $highlights !== []
                ? $highlights[0]
                : 'Auto-collected summary from Fandom Updates log for Update '.$updateNum.'.';

            if (preg_match(self::FORBIDDEN_REGEX, $headingRaw) === 1) {
                continue;
            }
            if (preg_match(self::FORBIDDEN_REGEX, $summary) === 1) {
                $summary = 'Auto-collected summary from Fandom Updates log for Update '.$updateNum.'.';
            }

            $hashPayload = [
                'update' => $updateNum,
                'date' => $date,
                'title' => $headingRaw,
                'luck' => $luck,
                'highlights' => $highlights,
                'items' => $featuredSlugs,
            ];

            $results[] = [
                '_update_num' => $updateNum,
                'id' => 'auto-fandom-update-'.$updateNum,
                'date' => $date,
                'window_type' => 'saturday',
                'badge' => 'Update '.$updateNum,
                'luck_multiplier' => $luck,
                'title' => $headingRaw !== '' ? $headingRaw : 'Steal a Brainrot Update '.$updateNum,
                'summary' => $summary,
                'highlights' => $highlights,
                'featured_item_slugs' => $featuredSlugs,
                'codes_dropped' => [],
                'news_slug' => '',
                'source' => 'auto_fandom',
                'source_hash' => hash('sha256', (string) json_encode($hashPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            ];
        }

        return $results;
    }

    /**
     * @return array<string, string> normalized label => slug
     */
    private function buildItemLookup(SeoGame $game): array
    {
        if (! Schema::hasTable('seo_items')) {
            return [];
        }
        $items = SeoItem::query()
            ->where('seo_game_id', $game->id)
            ->where('is_listed', true)
            ->get(['slug', 'name', 'display_name']);

        $lookup = [];
        foreach ($items as $item) {
            $slug = (string) $item->slug;
            foreach ([$item->name, $item->display_name, str_replace('-', ' ', $slug)] as $label) {
                $key = $this->normalizeLookupKey((string) $label);
                if ($key !== '' && strlen($key) >= 3) {
                    $lookup[$key] = $slug;
                }
            }
        }

        return $lookup;
    }

    /**
     * @param  array<string, string>  $lookup
     * @return list<string>
     */
    private function matchItemSlugs(string $sectionBody, array $lookup): array
    {
        if ($lookup === []) {
            return [];
        }
        $found = [];
        if (preg_match_all('/\[\[([^\]|#]+)(?:#[^\]|]+)?(?:\|([^\]]+))?\]\]/', $sectionBody, $links, PREG_SET_ORDER)) {
            foreach ($links as $match) {
                foreach ([$match[1], $match[2] ?? ''] as $candidate) {
                    $key = $this->normalizeLookupKey($candidate);
                    if ($key !== '' && isset($lookup[$key])) {
                        $slug = $lookup[$key];
                        $found[$slug] = $slug;
                        if (count($found) >= 6) {
                            return array_values($found);
                        }
                    }
                }
            }
        }

        return array_values($found);
    }

    private function normalizeLookupKey(string $text): string
    {
        $clean = strtolower(trim($text));
        $clean = preg_replace('/[^a-z0-9]+/', ' ', $clean) ?? '';

        return trim($clean);
    }

    private function extractDate(string $text): ?string
    {
        $months = 'January|February|March|April|May|June|July|August|September|October|November|December|Jan|Feb|Mar|Apr|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec';
        if (preg_match('/\b('.$months.')\.?\s+(\d{1,2}),?\s+(20\d{2})\b/iu', $text, $m)) {
            try {
                return CarbonImmutable::parse($m[1].' '.$m[2].', '.$m[3], SabWikiAdminAbuseScheduleService::TIMEZONE)->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }
        if (preg_match('/\b(20\d{2}-\d{2}-\d{2})\b/', $text, $m)) {
            return $m[1];
        }

        return null;
    }

    private function cleanWikiText(string $raw): string
    {
        $text = preg_replace('/\{\{[^}]*\}\}/', ' ', $raw) ?? $raw;
        $text = preg_replace('/\[\[[^\]|]+\|([^\]]+)\]\]/', '$1', $text) ?? $text;
        $text = preg_replace('/\[\[([^\]]+)\]\]/', '$1', $text) ?? $text;
        $text = str_replace(["'''", "''"], '', $text);
        $text = strip_tags($text);
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return trim($text);
    }

    private function extractWikitext(mixed $payload): string
    {
        if (! is_array($payload)) {
            return '';
        }
        $wikitext = $payload['parse']['wikitext'] ?? null;
        if (is_string($wikitext) && trim($wikitext) !== '') {
            return trim($wikitext);
        }
        if (is_array($wikitext) && isset($wikitext['*']) && is_string($wikitext['*']) && trim($wikitext['*']) !== '') {
            return trim($wikitext['*']);
        }

        return '';
    }

    /**
     * @return array<string, mixed>
     */
    private function loadPayload(string $path): array
    {
        if (! File::isFile($path)) {
            return [
                'verified_at' => CarbonImmutable::now(SabWikiAdminAbuseScheduleService::TIMEZONE)->toDateString(),
                'special_window' => null,
                'entries' => [],
            ];
        }
        $decoded = json_decode(File::get($path), true);

        return is_array($decoded) ? $decoded : [
            'verified_at' => CarbonImmutable::now(SabWikiAdminAbuseScheduleService::TIMEZONE)->toDateString(),
            'special_window' => null,
            'entries' => [],
        ];
    }
}

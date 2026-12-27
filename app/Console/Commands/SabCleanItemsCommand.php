<?php

namespace App\Console\Commands;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemAlias;
use App\Models\SeoSite;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabSitemapBuilder;
use App\Support\SabCanonicalSlugs;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SabCleanItemsCommand extends Command
{
    protected $signature = 'seo:sab-clean-items
        {--dry-run : Preview duplicate merges, misc unlistings, and rarity normalization without writing to DB}';

    protected $description = 'Idempotently merge 16 duplicate SAB items, unlist 12 non-character/empty-shell items, backfill frogo-clovero rarity, and normalize rarity casing';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $gameId = $this->resolveSabGameId();

        $hasWikiPageId = Schema::hasColumn('seo_items', 'wiki_page_id');
        $hasWikiUrl = Schema::hasColumn('seo_items', 'wiki_page_url');
        $hasWikiTitle = Schema::hasColumn('seo_items', 'wiki_page_title');
        $hasSourceUrl = Schema::hasColumn('seo_items', 'source_page_url');
        $hasTotalExists = Schema::hasColumn('seo_items', 'total_exists');
        $hasAliasesTable = Schema::hasTable('seo_item_aliases');

        $stats = [
            'duplicates_merged' => 0,
            'misc_unlisted' => 0,
            'rarity_backfilled' => 0,
            'rarity_normalized' => 0,
        ];

        foreach (SabCanonicalSlugs::DUPLICATE_SLUG_MAP as $legacySlug => $canonicalSlug) {
            $legacy = $this->itemsQuery($gameId)->where('slug', $legacySlug)->first();
            $canonical = $this->itemsQuery($gameId)->where('slug', $canonicalSlug)->first();
            if (! $legacy instanceof SeoItem || ! $canonical instanceof SeoItem) {
                continue;
            }

            $changed = $this->mergeDuplicatePair(
                $legacy,
                $canonical,
                $dryRun,
                $hasWikiPageId,
                $hasWikiUrl,
                $hasWikiTitle,
                $hasSourceUrl,
                $hasTotalExists,
                $hasAliasesTable,
            );

            if ($changed) {
                $stats['duplicates_merged']++;
                $this->line(sprintf(
                    '%s duplicate %s (#%d) -> %s (#%d)',
                    $dryRun ? '[dry-run] Would merge' : '[merged]',
                    $legacySlug,
                    $legacy->id,
                    $canonicalSlug,
                    $canonical->id,
                ));
            }
        }

        $miscItems = $this->itemsQuery($gameId)
            ->whereIn('slug', SabCanonicalSlugs::UNLISTED_MISC_AND_SHELL_SLUGS)
            ->get();

        foreach ($miscItems as $miscItem) {
            if (! $miscItem->is_listed && ! $miscItem->is_publish_html) {
                continue;
            }

            $stats['misc_unlisted']++;
            $this->line(sprintf(
                '%s misc/shell %s (#%d)',
                $dryRun ? '[dry-run] Would unlist' : '[unlisted]',
                $miscItem->slug,
                $miscItem->id,
            ));

            if (! $dryRun) {
                $miscItem->is_listed = false;
                $miscItem->is_publish_html = false;
                $miscItem->save();
            }
        }

        foreach (SabCanonicalSlugs::RARITY_BACKFILL_BY_SLUG as $targetSlug => $targetRarity) {
            $item = $this->itemsQuery($gameId)->where('slug', $targetSlug)->first();
            if (! $item instanceof SeoItem) {
                continue;
            }

            $currentRarity = SabCanonicalSlugs::normalizeStoredRarity($item->rarity);
            $attrs = is_array($item->attributes_json) ? $item->attributes_json : [];
            $rotRarity = is_array($attrs['rot_rocks'] ?? null)
                ? trim((string) ($attrs['rot_rocks']['rarity'] ?? ''))
                : null;

            $needsItemRarity = $currentRarity === '';
            $needsRotRarity = is_array($attrs['rot_rocks'] ?? null) && $rotRarity === '';

            if (! $needsItemRarity && ! $needsRotRarity) {
                continue;
            }

            $stats['rarity_backfilled']++;
            $this->line(sprintf(
                '%s rarity=%s on %s (#%d)',
                $dryRun ? '[dry-run] Would backfill' : '[backfilled]',
                $targetRarity,
                $item->slug,
                $item->id,
            ));

            if (! $dryRun) {
                if ($needsItemRarity) {
                    $item->rarity = $targetRarity;
                }
                if ($needsRotRarity) {
                    $attrs['rot_rocks']['rarity'] = $targetRarity;
                    $item->attributes_json = $attrs;
                }
                $item->save();
            }
        }

        $allItems = $this->itemsQuery($gameId)->orderBy('id')->get();
        foreach ($allItems as $item) {
            $rawRarity = (string) ($item->rarity ?? '');
            $normalizedRarity = SabCanonicalSlugs::normalizeStoredRarity($rawRarity);
            $rarityChanged = $normalizedRarity !== '' && $normalizedRarity !== $rawRarity;

            $attrs = is_array($item->attributes_json) ? $item->attributes_json : [];
            $rotRarityChanged = false;
            if (is_array($attrs['rot_rocks'] ?? null) && array_key_exists('rarity', $attrs['rot_rocks'])) {
                $rawRotRarity = (string) ($attrs['rot_rocks']['rarity'] ?? '');
                $normalizedRotRarity = SabCanonicalSlugs::normalizeStoredRarity($rawRotRarity);
                if ($normalizedRotRarity !== '' && $normalizedRotRarity !== $rawRotRarity) {
                    $attrs['rot_rocks']['rarity'] = $normalizedRotRarity;
                    $rotRarityChanged = true;
                }
            }

            if (! $rarityChanged && ! $rotRarityChanged) {
                continue;
            }

            $stats['rarity_normalized']++;
            if (! $dryRun) {
                if ($rarityChanged) {
                    $item->rarity = $normalizedRarity;
                }
                if ($rotRarityChanged) {
                    $item->attributes_json = $attrs;
                }
                $item->save();
            }
        }

        if (! $dryRun && array_sum($stats) > 0) {
            SabSitemapBuilder::forgetCache();
        }

        $this->info($dryRun ? 'SAB catalog cleanup dry-run completed.' : 'SAB catalog cleanup completed.');
        $this->line('Duplicates merged: '.$stats['duplicates_merged']);
        $this->line('Misc/shell items unlisted: '.$stats['misc_unlisted']);
        $this->line('Curated rarity backfilled: '.$stats['rarity_backfilled']);
        $this->line('Rarity casing normalized: '.$stats['rarity_normalized']);

        return self::SUCCESS;
    }

    private function resolveSabGameId(): ?int
    {
        if (! Schema::hasTable('seo_sites') || ! Schema::hasTable('seo_games')) {
            return null;
        }

        $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->first();
        if (! $site) {
            return null;
        }

        $game = SeoGame::query()
            ->where('seo_site_id', $site->id)
            ->where('slug', 'steal-a-brainrot')
            ->first();

        return $game ? (int) $game->id : null;
    }

    private function itemsQuery(?int $gameId): Builder
    {
        $query = SeoItem::query();
        if ($gameId !== null) {
            $query->where('seo_game_id', $gameId);
        }

        return $query;
    }

    private function mergeDuplicatePair(
        SeoItem $legacy,
        SeoItem $canonical,
        bool $dryRun,
        bool $hasWikiPageId,
        bool $hasWikiUrl,
        bool $hasWikiTitle,
        bool $hasSourceUrl,
        bool $hasTotalExists,
        bool $hasAliasesTable,
    ): bool {
        $legacyDirty = false;
        $canonicalDirty = false;

        $legacyWikiId = $hasWikiPageId && $legacy->wiki_page_id !== null
            ? (int) $legacy->wiki_page_id
            : null;

        if ($legacy->is_listed || $legacy->is_publish_html || $legacyWikiId !== null) {
            $legacyDirty = true;
        }

        $migrateWikiId = null;
        if ($hasWikiPageId && $canonical->wiki_page_id === null && $legacyWikiId !== null) {
            $occupiedByThirdItem = SeoItem::query()
                ->when($canonical->seo_game_id !== null, fn (Builder $q) => $q->where('seo_game_id', $canonical->seo_game_id))
                ->where('wiki_page_id', $legacyWikiId)
                ->whereNotIn('id', [$legacy->id, $canonical->id])
                ->exists();

            if (! $occupiedByThirdItem) {
                $migrateWikiId = $legacyWikiId;
                $canonicalDirty = true;
            }
        }

        if ($hasWikiUrl && trim((string) $canonical->wiki_page_url) === '' && trim((string) $legacy->wiki_page_url) !== '') {
            $canonical->wiki_page_url = $legacy->wiki_page_url;
            $canonicalDirty = true;
        }

        if ($hasWikiTitle && trim((string) $canonical->wiki_page_title) === '' && trim((string) $legacy->wiki_page_title) !== '') {
            $canonical->wiki_page_title = $legacy->wiki_page_title;
            $canonicalDirty = true;
        }

        if ($hasSourceUrl && trim((string) $canonical->source_page_url) === '' && trim((string) $legacy->source_page_url) !== '') {
            $canonical->source_page_url = $legacy->source_page_url;
            $canonicalDirty = true;
        }

        if (trim((string) $canonical->summary) === '' && trim((string) $legacy->summary) !== '') {
            $canonical->summary = $legacy->summary;
            $canonicalDirty = true;
        }

        if (trim((string) $canonical->description) === '' && trim((string) $legacy->description) !== '') {
            $canonical->description = $legacy->description;
            $canonicalDirty = true;
        }

        if ($hasTotalExists) {
            $legacyExists = $legacy->total_exists !== null ? (int) $legacy->total_exists : null;
            $canonicalExists = $canonical->total_exists !== null ? (int) $canonical->total_exists : null;
            $isFrozenRename = in_array((string) $legacy->slug, SabCanonicalSlugs::FROZEN_RENAME_LEGACY_SLUGS, true);

            if ($legacyExists !== null && $legacyExists > 0) {
                if ($canonicalExists === null || (! $isFrozenRename && $legacyExists > $canonicalExists)) {
                    $canonical->total_exists = $legacyExists;
                    $canonicalDirty = true;
                }
            }
        }

        $canonicalAttrs = is_array($canonical->attributes_json) ? $canonical->attributes_json : [];
        $legacyAttrs = is_array($legacy->attributes_json) ? $legacy->attributes_json : [];

        $canonicalRotId = trim((string) data_get($canonicalAttrs, 'rot_rocks.rot_id'));
        $legacyRotId = trim((string) data_get($legacyAttrs, 'rot_rocks.rot_id'));
        if ($canonicalRotId === '' && $legacyRotId !== '') {
            Arr::set($canonicalAttrs, 'rot_rocks.rot_id', $legacyRotId);
            $canonicalDirty = true;
        }

        $existingAliases = array_values(array_filter(
            array_map('strval', is_array($canonicalAttrs['aliases'] ?? null) ? $canonicalAttrs['aliases'] : []),
            static fn (string $v): bool => trim($v) !== '',
        ));
        $mergedAliases = $existingAliases;

        $candidateAliases = [trim((string) $legacy->slug)];
        $legacyName = trim((string) $legacy->name);
        if ($legacyName !== ''
            && strcasecmp($legacyName, trim((string) $canonical->name)) !== 0
            && ! str_contains(strtolower($legacyName), '(outdated')) {
            $candidateAliases[] = $legacyName;
        }

        foreach ($candidateAliases as $aliasValue) {
            if ($aliasValue !== '' && ! in_array($aliasValue, $mergedAliases, true)) {
                $mergedAliases[] = $aliasValue;
            }
        }

        if ($mergedAliases !== $existingAliases) {
            $canonicalAttrs['aliases'] = $mergedAliases;
            $canonical->attributes_json = $canonicalAttrs;
            $canonicalDirty = true;
        } elseif ($canonicalDirty) {
            $canonical->attributes_json = $canonicalAttrs;
        }

        $aliasesToReassign = $hasAliasesTable
            ? SeoItemAlias::query()
                ->where('seo_item_id', $legacy->id)
                ->get()
                ->filter(fn (SeoItemAlias $aliasRow): bool => ! SeoItemAlias::query()
                    ->where('seo_item_id', $canonical->id)
                    ->where('seo_value_source_id', $aliasRow->seo_value_source_id)
                    ->where('alias_name', $aliasRow->alias_name)
                    ->exists())
                ->values()
            : collect();
        if ($aliasesToReassign->isNotEmpty()) {
            $canonicalDirty = true;
        }

        if (! $legacyDirty && ! $canonicalDirty) {
            return false;
        }

        if ($dryRun) {
            return true;
        }

        DB::transaction(function () use (
            $legacy,
            $canonical,
            $legacyDirty,
            $canonicalDirty,
            $hasWikiPageId,
            $migrateWikiId,
            $aliasesToReassign,
        ): void {
            // Release wiki_page_id on the legacy row before assigning it to the canonical row to avoid unique key collisions.
            if ($legacyDirty) {
                $legacy->is_listed = false;
                $legacy->is_publish_html = false;
                if ($hasWikiPageId) {
                    $legacy->wiki_page_id = null;
                }
                $legacy->save();
            }

            if ($migrateWikiId !== null) {
                $canonical->wiki_page_id = $migrateWikiId;
            }

            if ($canonicalDirty) {
                $canonical->save();
            }

            foreach ($aliasesToReassign as $aliasRow) {
                $aliasRow->seo_item_id = $canonical->id;
                $aliasRow->save();
            }
        });

        return true;
    }
}

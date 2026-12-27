<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoSite;

class SabThinItemEnricherService
{
    /**
     * Enrich published Steal a Brainrot items with missing or short descriptions and missing summaries.
     * Existing descriptions meeting min_words and existing non-empty summaries are never overwritten.
     *
     * @param  array{dry_run?: bool, min_words?: int}  $options
     * @return array{
     *     scanned: int,
     *     descriptions_updated: int,
     *     summaries_updated: int,
     *     skipped_long_description: int,
     *     skipped_existing_summary: int,
     *     samples: list<array{slug: string, before_words: int, after_words: int, summary_added: bool}>
     * }
     */
    public function enrich(array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $minWords = max(20, (int) ($options['min_words'] ?? 55));

        $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->firstOrFail();
        $game = SeoGame::query()
            ->where('seo_site_id', $site->id)
            ->where('slug', 'steal-a-brainrot')
            ->firstOrFail();

        $items = SeoItem::query()
            ->where('seo_game_id', $game->id)
            ->where('is_publish_html', 1)
            ->with(['variants.currentValues.source'])
            ->orderBy('id')
            ->get();

        $rarityCounts = [];
        foreach ($items as $item) {
            $rarityKey = SabRenderService::canonicalRarityKey($item->rarity ?? null) ?: 'other';
            $rarityCounts[$rarityKey] = ($rarityCounts[$rarityKey] ?? 0) + 1;
        }

        $stats = [
            'scanned' => $items->count(),
            'descriptions_updated' => 0,
            'summaries_updated' => 0,
            'skipped_long_description' => 0,
            'skipped_existing_summary' => 0,
            'samples' => [],
        ];

        foreach ($items as $item) {
            $rawDescription = trim((string) ($item->description ?? ''));
            $beforeWords = $this->wordCount($rawDescription);
            $rawSummary = trim((string) ($item->summary ?? ''));

            $needsDescription = $beforeWords < $minWords;
            $needsSummary = $rawSummary === '';

            if (! $needsDescription) {
                $stats['skipped_long_description']++;
            }
            if (! $needsSummary) {
                $stats['skipped_existing_summary']++;
            }
            if (! $needsDescription && ! $needsSummary) {
                continue;
            }

            $baseVar = SabCanonicalValueResolver::resolveBaseVariant($item);
            $resolvedCv = SabCanonicalValueResolver::resolveVariantCurrentValue($baseVar);
            $robuxValue = SabCanonicalValueResolver::resolveItemRobuxValue($item, $resolvedCv, true);
            $demand = SabCanonicalValueResolver::resolveItemDemand($item, $resolvedCv);
            $trend = SabCanonicalValueResolver::resolveItemTrend($item);
            $verified = SabRenderService::itemVerifiedGameStats($item);

            $rarityKey = SabRenderService::canonicalRarityKey($item->rarity ?? null) ?: 'other';
            $rarityLabel = SabRenderService::canonicalRarityLabel($rarityKey) ?: trim((string) ($item->rarity ?: 'Brainrot'));
            $tierCount = (int) ($rarityCounts[$rarityKey] ?? 0);

            $afterWords = $beforeWords;
            $dirty = false;

            if ($needsDescription) {
                $newDescription = $this->buildDescription(
                    $item,
                    $rawDescription,
                    $rarityLabel,
                    $tierCount,
                    $verified,
                    $robuxValue,
                    $demand,
                    $trend,
                );
                $afterWords = $this->wordCount($newDescription);
                if ($newDescription !== $rawDescription) {
                    $item->description = $newDescription;
                    $stats['descriptions_updated']++;
                    $dirty = true;
                }
            }

            $summaryAdded = false;
            if ($needsSummary) {
                $newSummary = $this->buildSummary($item, $rarityLabel, $verified, $robuxValue, $demand);
                if ($newSummary !== '') {
                    $item->summary = $newSummary;
                    $stats['summaries_updated']++;
                    $summaryAdded = true;
                    $dirty = true;
                }
            }

            if ($dirty && count($stats['samples']) < 12) {
                $stats['samples'][] = [
                    'slug' => (string) $item->slug,
                    'before_words' => $beforeWords,
                    'after_words' => $afterWords,
                    'summary_added' => $summaryAdded,
                ];
            }

            if ($dirty && ! $dryRun) {
                $item->save();
            }
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $verified
     */
    private function buildDescription(
        SeoItem $item,
        string $existingDescription,
        string $rarityLabel,
        int $tierCount,
        array $verified,
        ?float $robuxValue,
        string $demand,
        string $trend,
    ): string {
        $name = trim((string) ($item->name ?: $item->slug));
        $variant = abs(crc32((string) $item->slug)) % 3;
        $cost = $verified['baseCostFormatted'] ?? null;
        $income = $verified['baseIncomeFormatted'] ?? null;
        $payback = $verified['paybackFormatted'] ?? null;
        $obtain = $verified['obtainMethod'] ?? null;
        $hasValue = $robuxValue !== null && $robuxValue > 0;

        $baseText = $this->stripContradictoryPending($existingDescription, $hasValue);
        $sentences = [];

        if ($baseText !== '') {
            $sentences[] = $this->ensureSentencePunctuation($baseText);
        } else {
            $sentences[] = match ($variant) {
                1 => "{$name} is a {$rarityLabel} entry in Steal a Brainrot tracked in our catalog and exist count database.",
                2 => "Tracked under the {$rarityLabel} tier in Steal a Brainrot, {$name} is indexed here with verified catalog facts and supply signals.",
                default => "{$name} is a {$rarityLabel} Brainrot in Steal a Brainrot with live catalog tracking and reference metrics on this page.",
            };
        }

        $lower = strtolower(implode(' ', $sentences));

        // Base stats and payback period (only when verified numbers exist).
        $statParts = [];
        if ($cost !== null && ! str_contains($lower, strtolower($cost))) {
            $statParts[] = "a base cost of {$cost}";
        }
        if ($income !== null && ! str_contains($lower, strtolower($income))) {
            $statParts[] = "base income of {$income}";
        }
        if ($statParts !== []) {
            $sentence = "{$name} is listed with ".implode(' and ', $statParts);
            if ($payback !== null && ! str_contains($lower, 'payback') && ! str_contains($lower, 'pays back')) {
                $sentence .= ", giving an approximate payback window of {$payback} before Rebirth or mutation bonuses";
            }
            $sentences[] = $sentence.'.';
        } elseif ($payback !== null && ! str_contains($lower, 'payback') && ! str_contains($lower, 'pays back')) {
            $sentences[] = "At its base earnings rate, {$name} takes roughly {$payback} to recover its listed base cost without multipliers.";
        }

        if ($obtain !== null && ! str_contains($lower, strtolower(substr($obtain, 0, min(18, strlen($obtain)))))) {
            $sentences[] = match ($variant) {
                1 => "Its recorded obtain path is {$obtain}.",
                2 => "Players can reference {$obtain} as the confirmed acquisition method for {$name}.",
                default => "Recorded obtain method: {$obtain}.",
            };
        }

        // Exist count / supply tracking note.
        if (! str_contains($lower, 'exist count') && ! str_contains($lower, 'known copies')) {
            if ($item->total_exists !== null && (int) $item->total_exists > 0) {
                $formattedExists = number_format((int) $item->total_exists);
                $sentences[] = "Our exist count tracker currently records approximately {$formattedExists} known copies of {$name}.";
            } else {
                $sentences[] = match ($variant) {
                    1 => "Exact copy totals for {$name} are not yet confirmed, so this page marks its exist count accordingly until verified supply data arrives.",
                    2 => "Tracked supply for {$name} updates whenever community exist count observations are confirmed rather than filling unknown totals with guesses.",
                    default => "Supply figures for {$name} reflect confirmed observations only, and unverified exist counts remain explicitly labeled.",
                };
            }
        }

        // Trade valuation or neutral unpriced guidance (never write pending copy on priced items).
        if ($hasValue) {
            $valText = number_format((int) round($robuxValue)).' ROBUX';
            $metaParts = [];
            if ($demand !== '') {
                $metaParts[] = strtolower($demand).' demand';
            }
            if ($trend !== '') {
                $metaParts[] = 'a '.strtolower($trend).' trend';
            }
            $metaSuffix = $metaParts !== [] ? ' with '.implode(' and ', $metaParts) : '';
            if (! str_contains($lower, 'robux')) {
                $sentences[] = "Current community trade valuation places the base variant at {$valText}{$metaSuffix}.";
            }
            $sentences[] = 'Applying mutations scales earnings from Gold (1.25x) up to Hacker (14x), so players should compare exact variants in the trading calculator before accepting offers.';
        } else {
            if (! str_contains($lower, 'not listed') && ! str_contains($lower, 'pending market observation')) {
                $sentences[] = "Because {$name} does not currently carry a community ROBUX trade listing, players typically evaluate it using its {$rarityLabel} tier, base income, and recorded obtain path.";
            }
            $sentences[] = 'Before placing it in a swap or consuming it for progression, compare its earnings alongside traits and mutation multipliers inside the trading calculator.';
        }

        if ($tierCount > 1 && $this->wordCount(implode(' ', $sentences)) < 68) {
            $tierLabel = number_format($tierCount);
            $sentences[] = match ($variant) {
                1 => "This entry is one of {$tierLabel} published {$rarityLabel} items indexed on SABExistCount for side-by-side rarity and income checks.",
                2 => "You can compare {$name} against the other {$tierLabel} published {$rarityLabel} entries in the Wiki and exist count list.",
                default => "Cross-checking {$name} across all {$tierLabel} published {$rarityLabel} Brainrots helps judge rarity placement and upgrade priority.",
            };
        }

        return trim(preg_replace('/\s{2,}/', ' ', implode(' ', $sentences)) ?: '');
    }

    /**
     * @param  array<string, mixed>  $verified
     */
    private function buildSummary(
        SeoItem $item,
        string $rarityLabel,
        array $verified,
        ?float $robuxValue,
        string $demand,
    ): string {
        $name = trim((string) ($item->name ?: $item->slug));
        $parts = ["{$name} is a {$rarityLabel} Brainrot in Steal a Brainrot"];
        if (($verified['baseCostFormatted'] ?? null) !== null) {
            $parts[] = 'priced at '.$verified['baseCostFormatted'];
        }
        if (($verified['baseIncomeFormatted'] ?? null) !== null) {
            $parts[] = 'earning '.$verified['baseIncomeFormatted'];
        }
        $summary = implode(', ', $parts).'.';

        if ($robuxValue !== null && $robuxValue > 0) {
            $valText = number_format((int) round($robuxValue)).' ROBUX';
            $demandNote = $demand !== '' ? ' ('.strtolower($demand).' demand)' : '';
            $summary .= " Base community trade value is {$valText}{$demandNote}.";
        } elseif (($verified['obtainMethod'] ?? null) !== null) {
            $summary .= ' Obtain method: '.$verified['obtainMethod'].'.';
        } else {
            $summary .= ' Track its rarity, stats, and exist count updates here.';
        }

        return $summary;
    }

    private function stripContradictoryPending(string $text, bool $hasValue): string
    {
        if (! $hasValue || $text === '' || stripos($text, 'pending market observation') === false) {
            return $text;
        }

        $cleaned = preg_replace('/\s*[^.!?\n]*\bpending\s+market\s+observation\.?/i', '', $text);

        return trim(is_string($cleaned) ? (string) preg_replace('/\s{2,}/', ' ', $cleaned) : $text);
    }

    private function ensureSentencePunctuation(string $text): string
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return '';
        }

        return preg_match('/[.!?]$/', $trimmed) === 1 ? $trimmed : $trimmed.'.';
    }

    private function wordCount(string $text): int
    {
        $plain = trim(strip_tags($text));

        return $plain === '' ? 0 : str_word_count($plain);
    }
}

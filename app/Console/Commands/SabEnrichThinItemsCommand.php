<?php

namespace App\Console\Commands;

use App\Services\Seo\SabThinItemEnricherService;
use Illuminate\Console\Command;

class SabEnrichThinItemsCommand extends Command
{
    protected $signature = 'seo:sab-enrich-thin-items
        {--dry-run : Report planned changes without saving or rebuilding catalogs}
        {--min-words=55 : Minimum word count threshold for descriptions}
        {--skip-catalogs : Skip rebuilding Wiki, Exist Count, and Calculator catalogs}';

    protected $description = 'Enrich published Steal a Brainrot items with missing or short descriptions and summaries using verified facts only';

    public function handle(SabThinItemEnricherService $enricher): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $minWords = max(20, (int) $this->option('min-words'));

        $stats = $enricher->enrich([
            'dry_run' => $dryRun,
            'min_words' => $minWords,
        ]);

        $prefix = $dryRun ? '[dry-run] ' : '';
        $this->info($prefix.'SAB thin item enrichment completed.');
        $this->line(sprintf(
            'Scanned: %d | Descriptions updated: %d | Summaries updated: %d | Kept long desc: %d | Kept summary: %d',
            $stats['scanned'],
            $stats['descriptions_updated'],
            $stats['summaries_updated'],
            $stats['skipped_long_description'],
            $stats['skipped_existing_summary'],
        ));

        foreach ($stats['samples'] as $sample) {
            $this->line(sprintf(
                '  - %-28s %3d -> %3d words%s',
                $sample['slug'],
                $sample['before_words'],
                $sample['after_words'],
                $sample['summary_added'] ? ' (+summary)' : '',
            ));
        }

        if (! $dryRun && ! (bool) $this->option('skip-catalogs')) {
            $this->call('seo:sab-wiki-catalog');
            $this->call('seo:sab-exist-count-catalog');
            $this->call('seo:sab-calculator-catalog');
        }

        return self::SUCCESS;
    }
}

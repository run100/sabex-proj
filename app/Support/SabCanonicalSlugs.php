<?php

namespace App\Support;

use App\Services\Seo\SabRenderService;

final class SabCanonicalSlugs
{
    /**
     * 16 pairs of historical renamed or misspelled duplicate slugs mapped to their canonical slugs.
     *
     * @var array<string, string>
     */
    public const DUPLICATE_SLUG_MAP = [
        'liril-laril' => 'lirili-larila',
        'cornetto-morsetto' => 'conetto-morsetto',
        'noo-my-examine' => 'noo-my-examen',
        'yess-my-examine' => 'yess-my-examen',
        'vampira-cappuccina' => 'vampira-cappucina',
        'trenoturbo-axolotrico-9000' => 'trenotubo-axolotrico-9000',
        'beluga-beluga' => 'belula-beluga',
        'ganganzelli-turlala' => 'ganganzelli-trulala',
        'brunito-mars' => 'brunito-marsito',
        'burguro-and-fryuro-outdated' => 'burguro-and-fryuro',
        'brr-es-teh-patapim' => 'brr-es-teh-patipum',
        'christmasmamat' => 'chrismasmamat',
        'kerkerkar-kurkur' => 'karkerkar-kurkur',
        'nooo-my-present' => 'noo-my-present',
        'ombrello-topolini' => 'ombrello-topolino',
        'piccionetta-macchina' => 'piccionetta-machina',
    ];

    /**
     * Legacy slugs frozen prior to an in-game rename whose stale stats must not overwrite active canonical stats.
     *
     * @var list<string>
     */
    public const FROZEN_RENAME_LEGACY_SLUGS = [
        'noo-my-examine',
        'yess-my-examine',
    ];

    /**
     * 12 non-character items (Gear/Base Skin), invalid placeholders, and empty shells to unlist and unpublish.
     *
     * @var list<string>
     */
    public const UNLISTED_MISC_AND_SHELL_SLUGS = [
        'flying-bee',
        'bee-emperor-base',
        'los-losers',
        'noo-my-eggs-egg',
        'aura-farm-boat',
        'chillin-clover',
        'chillin-pickle',
        'hokka-horloge',
        'ice-dragon',
        'lostototocitos',
        'smurf-cat',
        'vampiro-quesadillo',
    ];

    /**
     * Curated rarity backfills for retained items missing a stored rarity label.
     *
     * @var array<string, string>
     */
    public const RARITY_BACKFILL_BY_SLUG = [
        'frogo-clovero' => 'Secret',
    ];

    /**
     * Standard Brainrot rarity labels keyed by lowercase canonical key.
     *
     * @var array<string, string>
     */
    public const CANONICAL_RARITY_LABELS = [
        'common' => 'Common',
        'uncommon' => 'Uncommon',
        'rare' => 'Rare',
        'epic' => 'Epic',
        'legendary' => 'Legendary',
        'mythic' => 'Mythic',
        'brainrot god' => 'Brainrot God',
        'secret' => 'Secret',
        'og' => 'OG',
    ];

    /**
     * Known event rarity labels recognized by Fandom Wiki Infobox parsing.
     *
     * @var array<string, string>
     */
    public const WIKI_EVENT_RARITY_LABELS = [
        'christmas' => 'Christmas',
        'festive' => 'Festive',
        'spooky' => 'Spooky',
        'admin' => 'Admin',
        'taco' => 'Taco',
        'honey' => 'Honey',
    ];

    public static function canonicalSlug(?string $slug): string
    {
        $clean = strtolower(trim((string) $slug));
        if ($clean === '') {
            return '';
        }

        if (isset(self::DUPLICATE_SLUG_MAP[$clean])) {
            return self::DUPLICATE_SLUG_MAP[$clean];
        }

        return SabRenderService::productPublicSlug($clean);
    }

    public static function isDuplicateAliasSlug(?string $slug): bool
    {
        $clean = strtolower(trim((string) $slug));
        if ($clean === '') {
            return false;
        }

        return isset(self::DUPLICATE_SLUG_MAP[$clean])
            || SabRenderService::productPublicSlug($clean) !== $clean;
    }

    public static function isUnlistedMiscOrShellSlug(?string $slug): bool
    {
        $clean = strtolower(trim((string) $slug));

        return $clean !== '' && in_array($clean, self::UNLISTED_MISC_AND_SHELL_SLUGS, true);
    }

    /**
     * Normalize stored or remote rarity labels to canonical casing while preserving non-standard event tags.
     */
    public static function normalizeStoredRarity(?string $raw): string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return '';
        }

        $key = SabRenderService::canonicalRarityKey($trimmed);
        if (isset(self::CANONICAL_RARITY_LABELS[$key])) {
            return self::CANONICAL_RARITY_LABELS[$key];
        }

        if (isset(self::WIKI_EVENT_RARITY_LABELS[$key])) {
            return self::WIKI_EVENT_RARITY_LABELS[$key];
        }

        return $trimmed;
    }

    /**
     * Normalize Fandom Wiki Infobox rarity strings to canonical casing, returning '' for unrecognized tokens.
     */
    public static function normalizeWikiRarity(?string $raw): string
    {
        $key = SabRenderService::canonicalRarityKey($raw);
        if (isset(self::CANONICAL_RARITY_LABELS[$key])) {
            return self::CANONICAL_RARITY_LABELS[$key];
        }

        if (isset(self::WIKI_EVENT_RARITY_LABELS[$key])) {
            return self::WIKI_EVENT_RARITY_LABELS[$key];
        }

        return '';
    }
}

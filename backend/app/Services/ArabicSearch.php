<?php

namespace App\Services;

/**
 * Normalizes the common Arabic spelling variants customers actually type
 * differently from how a product name is stored — hamza forms (أ/إ/آ) typed
 * as a bare alef (ا) because it's the easier key to reach, and the
 * ة/ه and ى/ي pairs that get typed interchangeably. A product named "أرز
 * بسمتي" wasn't matching a search for "ارز" at all before this: the two are
 * different Unicode characters, so a literal LIKE comparison treated them as
 * completely unrelated text. Both sides of a search comparison need the same
 * normalization applied, or the "match" never lines up.
 *
 * This does NOT catch an actually-missing/extra letter (e.g. "كتشب" vs
 * "كاتشب") — that's a typo-tolerance problem, not a spelling-variant one,
 * and needs real fuzzy search (see MeilisearchService) rather than a fixed
 * character substitution.
 */
class ArabicSearch
{
    public static function normalize(string $text): string
    {
        $text = str_replace(['أ', 'إ', 'آ'], 'ا', $text);
        $text = str_replace('ة', 'ه', $text);
        $text = str_replace('ى', 'ي', $text);
        return $text;
    }

    /** The same substitutions as normalize(), as a raw SQL expression over
     * the given column — so a query can compare a column's normalized form
     * against an already-normalized search term without pulling every row
     * into PHP first. */
    public static function normalizedColumnSql(string $column): string
    {
        return "replace(replace(replace(replace(replace({$column}, 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ة', 'ه'), 'ى', 'ي')";
    }
}

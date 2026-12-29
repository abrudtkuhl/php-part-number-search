<?php

declare(strict_types=1);

namespace PartSearch;

/**
 * Builds the comparison keys stored in normalized_* columns.
 *
 * The normalized key uppercases the value and drops everything that is not
 * a letter or digit, so "C9500-16X-E", "C9500 16X E" and "c950016xe" all
 * become "C950016XE". Letters are kept as they are, so the "-A" and "-E"
 * license variants stay different keys.
 *
 * The confusable key additionally folds characters people mix up when
 * reading a label: O to 0, and I or L to 1. It is only used for a lower
 * "similar" tier, never for exact matches.
 */
final class Normalizer
{
    public static function normalize(string $value): string
    {
        $upper = strtoupper(trim($value));

        return (string) preg_replace('/[^A-Z0-9]/', '', $upper);
    }

    public static function confusableKey(string $value): string
    {
        return strtr(self::normalize($value), ['O' => '0', 'I' => '1', 'L' => '1']);
    }

    /** Escape LIKE wildcards so user input is matched literally. */
    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}

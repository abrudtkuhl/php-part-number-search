<?php

declare(strict_types=1);

namespace PartSearch;

/**
 * Splits a search box entry into a part-number part and spec filters.
 *
 * "48 port PoE"          -> ports 48, poe true, text ""
 * "C9300 48 port"       -> text "C9300", ports 48
 * "C9500-16X-E"         -> text "C9500-16X-E"
 */
final class QueryParser
{
    /**
     * @return array{text: string, ports: ?int, poe: ?bool}
     */
    public static function parse(string $query): array
    {
        $text = ' ' . trim($query) . ' ';
        $ports = null;
        $poe = null;

        if (preg_match('/\b(\d{1,3})\s*-?\s*ports?\b/i', $text, $m) === 1) {
            $ports = (int) $m[1];
            $text = str_replace($m[0], ' ', $text);
        }

        if (preg_match('/\bnon[\s-]*poe\b/i', $text, $m) === 1) {
            $poe = false;
            $text = str_replace($m[0], ' ', $text);
        } elseif (preg_match('/\bpoe\+{0,2}/i', $text, $m) === 1) {
            $poe = true;
            $text = str_replace($m[0], ' ', $text);
        }

        $text = trim((string) preg_replace('/\s+/', ' ', $text));

        return ['text' => $text, 'ports' => $ports, 'poe' => $poe];
    }
}

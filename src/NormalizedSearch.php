<?php

declare(strict_types=1);

namespace PartSearch;

use mysqli;

/**
 * Normalized search.
 *
 * 1. Parse spec phrases ("48 port", "PoE") out of the query and fold them into the filters.
 * 2. Normalize what is left (uppercase, letters and digits only).
 * 3. Pull candidates with indexed lookups on the normalized and confusable keys
 *    of products and aliases, plus a small fuzzy net.
 * 4. Score each candidate in PHP and rank: exact, prefix, contains, similar.
 * 5. Within each tier, group by condition (new, then refurbished).
 */
final class NormalizedSearch
{
    public const TIER_EXACT = 1;
    public const TIER_PREFIX = 2;
    public const TIER_CONTAINS = 3;
    public const TIER_SIMILAR = 4;
    public const TIER_BROWSE = 5;

    private const CONDITION_ORDER = ['new' => 0, 'refurbished' => 1];

    public function __construct(private readonly mysqli $db)
    {
    }

    /**
     * @return array{parsed: array{text: string, ports: ?int, poe: ?bool}, key: string, results: list<array<string, mixed>>}
     */
    public function search(string $query, Filters $filters): array
    {
        $parsed = QueryParser::parse($query);
        $filters = $filters->withParsedSpecs($parsed['ports'], $parsed['poe']);
        $key = Normalizer::normalize($parsed['text']);

        $products = $this->loadCandidates($key, $filters);
        $aliases = $this->loadAliases(array_map(static fn (array $p): int => (int) $p['id'], $products));

        $results = [];
        foreach ($products as $product) {
            $id = (int) $product['id'];
            $scored = $key === ''
                ? ['tier' => self::TIER_BROWSE, 'label' => null, 'matched_alias' => null, 'sub' => 0]
                : $this->score($key, $product, $aliases[$id] ?? []);

            if ($scored === null) {
                continue;
            }

            $product['aliases'] = array_map(static fn (array $a): string => $a['alias'], $aliases[$id] ?? []);
            $product['match_tier'] = $scored['tier'];
            $product['match_label'] = $scored['label'];
            $product['matched_alias'] = $scored['matched_alias'];
            $product['match_sub'] = $scored['sub'] ?? 0;
            $results[] = $product;
        }

        usort($results, [self::class, 'compare']);

        return ['parsed' => $parsed, 'key' => $key, 'results' => $results];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadCandidates(string $key, Filters $filters): array
    {
        $f = $filters->toSql('p');
        $sql = 'SELECT p.* FROM products p WHERE 1 = 1' . $f['sql'];
        $types = $f['types'];
        $params = $f['params'];

        if ($key !== '') {
            $confusable = Normalizer::confusableKey($key);
            $prefix = Normalizer::escapeLike($key) . '%';
            $contains = '%' . Normalizer::escapeLike($key) . '%';
            // Fuzzy net: anything sharing the first three characters of the key.
            // Short keys skip it, otherwise a one or two character query would pull in most of the table.
            $fuzzy = (strlen($key) >= 4 ? Normalizer::escapeLike(substr($key, 0, 3)) : $key) . '%';

            $sql .= " AND (
                p.normalized_part_number = ?
                OR p.normalized_part_number LIKE ? ESCAPE '\\\\'
                OR p.normalized_part_number LIKE ? ESCAPE '\\\\'
                OR p.confusable_part_number = ?
                OR p.normalized_part_number LIKE ? ESCAPE '\\\\'
                OR EXISTS (
                    SELECT 1 FROM part_aliases a
                    WHERE a.product_id = p.id
                      AND (a.normalized_alias = ? OR a.normalized_alias LIKE ? ESCAPE '\\\\' OR a.confusable_alias = ?)
                )
            )";
            $types .= 'ssssssss';
            array_push($params, $key, $prefix, $contains, $confusable, $fuzzy, $key, $contains, $confusable);
        }

        return NaiveSearch::fetchAll($this->db, $sql, $types, $params);
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<array{alias: string, normalized_alias: string, confusable_alias: string}>>
     */
    private function loadAliases(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $rows = NaiveSearch::fetchAll(
            $this->db,
            "SELECT product_id, alias, normalized_alias, confusable_alias FROM part_aliases WHERE product_id IN ({$placeholders}) ORDER BY alias",
            str_repeat('i', count($ids)),
            $ids,
        );

        $byProduct = [];
        foreach ($rows as $row) {
            $byProduct[(int) $row['product_id']][] = [
                'alias' => (string) $row['alias'],
                'normalized_alias' => (string) $row['normalized_alias'],
                'confusable_alias' => (string) $row['confusable_alias'],
            ];
        }

        return $byProduct;
    }

    /**
     * @param array<string, mixed> $product
     * @param list<array{alias: string, normalized_alias: string, confusable_alias: string}> $aliases
     * @return array{tier: int, label: string, matched_alias: ?string, sub?: int}|null
     */
    private function score(string $key, array $product, array $aliases): ?array
    {
        $partKey = (string) $product['normalized_part_number'];
        $aliasKeys = array_column($aliases, 'normalized_alias', 'alias');

        if ($partKey === $key) {
            return ['tier' => self::TIER_EXACT, 'label' => 'Exact match', 'matched_alias' => null];
        }
        foreach ($aliasKeys as $alias => $aliasKey) {
            if ($aliasKey === $key) {
                return ['tier' => self::TIER_EXACT, 'label' => 'Exact match on alias', 'matched_alias' => (string) $alias];
            }
        }

        if (str_starts_with($partKey, $key)) {
            return ['tier' => self::TIER_PREFIX, 'label' => 'Starts with your search', 'matched_alias' => null];
        }
        foreach ($aliasKeys as $alias => $aliasKey) {
            if (str_starts_with($aliasKey, $key)) {
                return ['tier' => self::TIER_PREFIX, 'label' => 'Alias starts with your search', 'matched_alias' => (string) $alias];
            }
        }

        if (strlen($key) >= 3 && str_contains($partKey, $key)) {
            return ['tier' => self::TIER_CONTAINS, 'label' => 'Contains your search', 'matched_alias' => null];
        }
        foreach ($aliasKeys as $alias => $aliasKey) {
            if (strlen($key) >= 3 && str_contains($aliasKey, $key)) {
                return ['tier' => self::TIER_CONTAINS, 'label' => 'Alias contains your search', 'matched_alias' => (string) $alias];
            }
        }

        // Similar: 0/O (and 1/I/L) mix-ups, or a typo within a small edit distance.
        $confusable = Normalizer::confusableKey($key);
        $candidates = [(string) $product['confusable_part_number'] => null];
        foreach ($aliases as $a) {
            if (!array_key_exists($a['confusable_alias'], $candidates)) {
                $candidates[$a['confusable_alias']] = $a['alias'];
            }
        }
        foreach ($candidates as $candidateKey => $alias) {
            $candidateKey = (string) $candidateKey;
            if ($candidateKey === $confusable || (strlen($key) >= 4 && str_starts_with($candidateKey, $confusable))) {
                return ['tier' => self::TIER_SIMILAR, 'label' => 'Similar (0/O or 1/I mix-up)', 'matched_alias' => $alias, 'sub' => 0];
            }
        }

        $maxDistance = strlen($key) >= 8 ? 2 : (strlen($key) >= 5 ? 1 : 0);
        if ($maxDistance > 0) {
            $best = levenshtein($key, $partKey);
            foreach ($aliasKeys as $aliasKey) {
                $best = min($best, levenshtein($key, $aliasKey));
            }
            if ($best <= $maxDistance) {
                return ['tier' => self::TIER_SIMILAR, 'label' => 'Similar (possible typo)', 'matched_alias' => null, 'sub' => 1];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function compare(array $a, array $b): int
    {
        return [$a['match_tier'], $a['match_sub'], self::CONDITION_ORDER[$a['condition']] ?? 9, $a['normalized_part_number'], $a['part_number']]
            <=> [$b['match_tier'], $b['match_sub'], self::CONDITION_ORDER[$b['condition']] ?? 9, $b['normalized_part_number'], $b['part_number']];
    }

    /** @return list<string> */
    public function brands(): array
    {
        return array_map(
            static fn (array $r): string => (string) $r['brand'],
            NaiveSearch::fetchAll($this->db, 'SELECT DISTINCT brand FROM products ORDER BY brand', '', []),
        );
    }

    /** @return list<int> */
    public function portCounts(): array
    {
        return array_map(
            static fn (array $r): int => (int) $r['ports'],
            NaiveSearch::fetchAll($this->db, 'SELECT DISTINCT ports FROM products WHERE ports IS NOT NULL ORDER BY ports', '', []),
        );
    }
}

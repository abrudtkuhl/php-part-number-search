<?php

declare(strict_types=1);

namespace PartSearch;

use mysqli;

/**
 * Naive search: the query string is used as typed, with a LIKE '%...%' on the
 * stored part number. Punctuation has to line up, so "C950016XE" finds nothing.
 */
final class NaiveSearch
{
    public function __construct(private readonly mysqli $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function search(string $query, Filters $filters): array
    {
        $query = trim($query);
        $f = $filters->toSql('p');

        $sql = 'SELECT p.* FROM products p WHERE 1 = 1';
        $types = '';
        $params = [];

        if ($query !== '') {
            $sql .= " AND p.part_number LIKE CONCAT('%', ?, '%') ESCAPE '\\\\'";
            $types .= 's';
            $params[] = Normalizer::escapeLike($query);
        }

        $sql .= $f['sql'] . " ORDER BY p.condition, p.part_number";
        $types .= $f['types'];
        $params = [...$params, ...$f['params']];

        return self::fetchAll($this->db, $sql, $types, $params);
    }

    /**
     * @param list<string|int> $params
     * @return list<array<string, mixed>>
     */
    public static function fetchAll(mysqli $db, string $sql, string $types, array $params): array
    {
        $stmt = $db->prepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }
}

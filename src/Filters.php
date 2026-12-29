<?php

declare(strict_types=1);

namespace PartSearch;

/** Structured filters shared by the naive and normalized searches. */
final class Filters
{
    public function __construct(
        public readonly ?string $condition = null,
        public readonly ?string $brand = null,
        public readonly ?int $ports = null,
        public readonly ?bool $poe = null,
    ) {
    }

    /**
     * Build a WHERE fragment (starting with " AND " or empty) and its bound params.
     *
     * @return array{sql: string, types: string, params: list<string|int>}
     */
    public function toSql(string $alias = 'p'): array
    {
        $sql = '';
        $types = '';
        $params = [];

        if ($this->condition !== null) {
            $sql .= " AND {$alias}.condition = ?";
            $types .= 's';
            $params[] = $this->condition;
        }
        if ($this->brand !== null) {
            $sql .= " AND {$alias}.brand = ?";
            $types .= 's';
            $params[] = $this->brand;
        }
        if ($this->ports !== null) {
            $sql .= " AND {$alias}.ports = ?";
            $types .= 'i';
            $params[] = $this->ports;
        }
        if ($this->poe !== null) {
            $sql .= " AND {$alias}.poe = ?";
            $types .= 'i';
            $params[] = $this->poe ? 1 : 0;
        }

        return ['sql' => $sql, 'types' => $types, 'params' => $params];
    }

    public function withParsedSpecs(?int $ports, ?bool $poe): self
    {
        return new self(
            $this->condition,
            $this->brand,
            $this->ports ?? $ports,
            $this->poe ?? $poe,
        );
    }
}

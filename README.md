# PHP part-number search

A small demo of part-number search in plain PHP 8 and mysqli, backed by MariaDB. No framework.

Buyers often drop the punctuation from a part number. They type `C950016XE` or `C9500 16X E` when the catalog stores `C9500-16X-E`. A naive `WHERE part_number LIKE '%C950016XE%'` finds nothing, and the storefront tells someone a part is unavailable when it is sitting in stock. This demo puts that naive search next to a normalized search so you can see the difference.

I led a 7-person search team at Ford.

## What it shows

- **Naive search**: the query as typed, matched with `LIKE '%...%'` on the stored part number.
- **Normalized search**: uppercase, strip punctuation and whitespace, then match against a normalized part-number column and an alias table. Exact matches rank first, then prefix matches, then contains, then similar (0/O mix-ups and small typos). Within each tier, results are grouped by condition (new, then refurbished).
- **Filters**: condition, brand, and port count.
- **Spec queries**: typing `48 port PoE` pulls out the port count and PoE requirement. If there is also a part number, like `C9300 48 port`, both apply.

Try these on the page:

| Query | Naive | Normalized |
| --- | --- | --- |
| `C9500-16X-E` | finds it | exact match, first |
| `C9500 16X E` | 0 results | exact match, first |
| `C950016XE` | 0 results | exact match, first |
| `C9500-16X-E=` | 0 results | resolves to C9500-16X-E |
| `C95O016XE` (letter O) | 0 results | C9500-16X-E as "similar", not exact |
| `48 port PoE` | 0 results | only 48-port PoE products |

`C9500-16X-A` (Network Advantage) is a different product from `C9500-16X-E` (Network Essentials). Normalization removes punctuation, not letters, so one is never an exact match for the other. It can show up lower down as "similar", because it is one character off.

## Run it

You need Docker with Compose.

```bash
docker compose up --build
```

Then open http://localhost:8080.

MariaDB loads `db/schema.sql` and `db/seed.sql` the first time the database volume is created. To reload the sample data from scratch, run `docker compose down -v` and start again.

Without Docker, point a PHP 8.2+ install with mysqli at any MariaDB or MySQL database:

```bash
mariadb -u root -e "CREATE DATABASE parts_search; CREATE USER 'parts'@'localhost' IDENTIFIED BY 'parts'; GRANT ALL ON parts_search.* TO 'parts'@'localhost';"
mariadb -u parts -pparts parts_search < db/schema.sql
mariadb -u parts -pparts parts_search < db/seed.sql
composer install
php -S localhost:8080 -t public
```

Connection settings come from `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS`. They default to `127.0.0.1`, `3306`, `parts_search`, `parts`, and `parts`.

## Tests

The tests talk to a real MariaDB through mysqli. They drop and reload the sample schema first, so use a development database.

```bash
composer install
vendor/bin/phpunit
```

GitHub Actions runs the same suite against a MariaDB service on PHP 8.2, 8.3, and 8.4.

## Sample data

Everything in `db/seed.sql` is **sample data**. The part numbers are public manufacturer identifiers for common switches and routers (Cisco, plus a few Juniper, Arista, and Aruba models). Prices are illustrative, not real quotes. There are 26 models and 43 rows, because some models are listed both new and refurbished. Aliases cover the spare (`=`) and wholesale (`-WS`) suffixes, slash variants like `ISR4331/K9`, and regional suffixes like `JL256A#ABA`.

`db/generate-seed.php` regenerates `db/seed.sql` and computes the normalized keys with the same `Normalizer` class the search uses.

## Design notes

**Normalization key.** `Normalizer::normalize()` uppercases the input and removes every character that is not `A-Z` or `0-9`. `C9500-16X-E`, `C9500 16X E`, and `c950016xe` all become `C950016XE`. The key is stored in `products.normalized_part_number` and `part_aliases.normalized_alias` when the row is written, so search compares stored keys instead of transforming columns at query time.

**Alias table.** `part_aliases` maps alternate spellings and order codes to a product. An exact match on a normalized alias counts as an exact match, and the page shows which alias matched.

**Ranking.** Candidates come from SQL, then PHP scores each one:

1. Exact: normalized part number or alias equals the query key.
2. Prefix: the key starts with the query, so `C9500` lists the C9500 family.
3. Contains: the key contains the query (queries of 3+ characters).
4. Similar: the confusable keys match (see below), or the edit distance is small (1 for keys of 5 to 7 characters, 2 for 8 or more).

Within a tier, new listings come before refurbished ones, so each condition forms one group.

**0/O confusion.** A second key, `confusable_part_number`, also folds `O` to `0` and `I`/`L` to `1`. It is only used for the "similar" tier. A query like `C95O016XE` finds `C9500-16X-E`, but it is labeled similar, never exact, so folding can't turn a near match into an exact one. Exact matching always uses the unfolded key.

**Why not just FULLTEXT?** Full-text search splits on punctuation and treats tokens as words. `C9500-16X-E` becomes pieces like `C9500`, `16X`, and `E`, and `C950016XE` is one token that matches none of them. Full-text also has a minimum token length and no notion of "the whole part number, ignoring punctuation". A normalized key gives exact, predictable matching on the identifier itself. Full-text is still useful for titles and descriptions, and the two can sit side by side.

**Indexing.** `normalized_part_number`, `confusable_part_number`, and the alias equivalents are indexed. Exact lookups and prefix `LIKE 'abc%'` use those indexes. Contains (`LIKE '%abc%'`) and edit distance can't use a B-tree index, which is fine for a fallback tier on a modest catalog. At larger scale, run the exact and prefix lookups first and only fall back to the slower tiers when they return too little.

**Escaping and binding.** Every query uses prepared statements. User input inside `LIKE` patterns is escaped, so a typed `%` or `_` is matched literally instead of acting as a wildcard.

**Dropping this into an existing mysqli codebase.** It can go in incrementally:

1. Add the normalized and confusable columns and the alias table, plus indexes.
2. Backfill them with the same normalization function, and keep them updated wherever products or aliases are written.
3. Run the normalized search next to the existing `LIKE` search and compare results, the way this page does.
4. Switch the storefront over once the normalized results look right. The old query can stay as a fallback.

## One AI-generated change I had to correct

I built this with an AI coding assistant and reviewed what it produced. One change looked fine but was wrong.

To decide whether a 0/O match came from the part number itself or from an alias, the scoring code built a map from confusable key to alias, using `null` to mean "this key belongs to the part number":

```php
$candidates = [(string) $product['confusable_part_number'] => null];
foreach ($aliases as $a) {
    $candidates[$a['confusable_alias']] ??= $a['alias'];
}
```

The `??=` operator treats an existing `null` as missing, so the `C9500-16X-E=` alias, which has the same confusable key as the part number, overwrote the `null`. Searching `C95O016XE` then showed "Matched alias: C9500-16X-E=" on C9500-16X-E, even though its own part number matched. The tests I had at that point still passed, because none of them checked the alias label. I caught it by reading the rendered page. The fix only fills the entry when the key isn't already in the map:

```php
if (!array_key_exists($a['confusable_alias'], $candidates)) {
    $candidates[$a['confusable_alias']] = $a['alias'];
}
```

I also added a test assertion that `matched_alias` is null for that query.

## License

MIT

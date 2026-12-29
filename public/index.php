<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use PartSearch\Database;
use PartSearch\Filters;
use PartSearch\NaiveSearch;
use PartSearch\NormalizedSearch;

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(string|float $price): string
{
    return '$' . number_format((float) $price, 2);
}

$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$condition = is_string($_GET['condition'] ?? null) && in_array($_GET['condition'], ['new', 'refurbished'], true) ? $_GET['condition'] : null;
$brand = is_string($_GET['brand'] ?? null) && $_GET['brand'] !== '' ? $_GET['brand'] : null;
$ports = is_string($_GET['ports'] ?? null) && ctype_digit($_GET['ports']) ? (int) $_GET['ports'] : null;

try {
    $db = Database::connect();
    $normalizedSearch = new NormalizedSearch($db);
    $brands = $normalizedSearch->brands();
    $portCounts = $normalizedSearch->portCounts();
    if ($brand !== null && !in_array($brand, $brands, true)) {
        $brand = null;
    }

    $filters = new Filters($condition, $brand, $ports);
    // The naive search gets the raw text, the way a plain LIKE search box would.
    $naive = (new NaiveSearch($db))->search($query, $filters);
    $normalized = $normalizedSearch->search($query, $filters);
    $error = null;
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    $error = 'The database is not reachable. Check that MariaDB is running and seeded.';
    $naive = [];
    $normalized = ['parsed' => ['text' => $query, 'ports' => null, 'poe' => null], 'key' => '', 'results' => []];
    $brands = [];
    $portCounts = [];
}

$parsed = $normalized['parsed'];
$specNotes = [];
if ($parsed['ports'] !== null) {
    $specNotes[] = $parsed['ports'] . ' ports';
}
if ($parsed['poe'] !== null) {
    $specNotes[] = $parsed['poe'] ? 'PoE' : 'no PoE';
}

/**
 * @param list<array<string, mixed>> $rows
 */
function renderRows(array $rows, bool $showMatch): void
{
    if ($rows === []) {
        echo '<p class="empty">No results.</p>';
        return;
    }

    $lastGroup = null;
    foreach ($rows as $row) {
        $group = $showMatch
            ? $row['match_tier'] . '|' . $row['match_label'] . '|' . $row['condition']
            : (string) $row['condition'];
        if ($group !== $lastGroup) {
            if ($lastGroup !== null) {
                echo '</ul>';
            }
            $heading = ucfirst((string) $row['condition']);
            if ($showMatch && $row['match_label'] !== null) {
                $heading = $row['match_label'] . ': ' . strtolower($heading);
            }
            echo '<h3 class="group">' . h($heading) . '</h3><ul class="results">';
            $lastGroup = $group;
        }
        echo '<li class="result">';
        echo '<span class="pn">' . h((string) $row['part_number']) . '</span> ';
        echo '<span class="cond cond-' . h((string) $row['condition']) . '">' . h(ucfirst((string) $row['condition'])) . '</span>';
        echo '<span class="title">' . h((string) $row['title']) . '</span>';
        echo '<span class="meta">' . h((string) $row['brand']) . ' &middot; ' . h((string) $row['ports']) . ' ports &middot; ' . ($row['poe'] ? 'PoE' : 'No PoE') . ' &middot; ' . h(money($row['price'])) . '</span>';
        if ($showMatch && !empty($row['matched_alias'])) {
            echo '<span class="alias">Matched alias: ' . h((string) $row['matched_alias']) . '</span>';
        }
        if ($showMatch && !empty($row['aliases'])) {
            echo '<span class="alias">Also sold as: ' . h(implode(', ', $row['aliases'])) . '</span>';
        }
        echo '</li>';
    }
    echo '</ul>';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Part-number search demo</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<main>
    <h1>Part-number search demo</h1>
    <p class="lede">Buyers often drop the punctuation from a part number, typing <code>C950016XE</code> instead of <code>C9500-16X-E</code>. A plain <code>LIKE</code> search returns nothing. The normalized search compares letters and digits only, checks an alias table, and ranks exact matches first.</p>
    <p class="sample">All products and prices on this page are sample data.</p>

    <?php if ($error !== null): ?>
        <p class="error" role="alert"><?= h($error) ?></p>
    <?php endif; ?>

    <form method="get" action="" class="search" role="search">
        <div class="field field-query">
            <label for="q">Part number or spec</label>
            <input type="search" id="q" name="q" value="<?= h($query) ?>" placeholder="C950016XE or 48 port PoE" autocomplete="off">
        </div>
        <div class="field">
            <label for="condition">Condition</label>
            <select id="condition" name="condition">
                <option value="">Any</option>
                <option value="new"<?= $condition === 'new' ? ' selected' : '' ?>>New</option>
                <option value="refurbished"<?= $condition === 'refurbished' ? ' selected' : '' ?>>Refurbished</option>
            </select>
        </div>
        <div class="field">
            <label for="brand">Brand</label>
            <select id="brand" name="brand">
                <option value="">Any</option>
                <?php foreach ($brands as $b): ?>
                    <option value="<?= h($b) ?>"<?= $brand === $b ? ' selected' : '' ?>><?= h($b) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="ports">Ports</label>
            <select id="ports" name="ports">
                <option value="">Any</option>
                <?php foreach ($portCounts as $p): ?>
                    <option value="<?= $p ?>"<?= $ports === $p ? ' selected' : '' ?>><?= $p ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit">Search</button>
    </form>

    <p class="examples">Try:
        <a href="?q=C9500-16X-E">C9500-16X-E</a>,
        <a href="?q=C9500+16X+E">C9500 16X E</a>,
        <a href="?q=C950016XE">C950016XE</a>,
        <a href="?q=C9500-16X-E%3D">C9500-16X-E=</a>,
        <a href="?q=C95O016XE">C95O016XE</a> (letter O),
        <a href="?q=48+port+PoE">48 port PoE</a>
    </p>

    <?php if ($query !== '' || $condition !== null || $brand !== null || $ports !== null): ?>
        <p class="parsed">
            Normalized key: <code><?= $normalized['key'] !== '' ? h($normalized['key']) : '(none)' ?></code>
            <?php if ($specNotes !== []): ?>
                &middot; Spec filters from query: <?= h(implode(', ', $specNotes)) ?>
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <div class="columns">
        <section aria-labelledby="naive-heading">
            <h2 id="naive-heading">Naive <code>LIKE '%...%'</code></h2>
            <p class="count"><?= count($naive) ?> result<?= count($naive) === 1 ? '' : 's' ?></p>
            <?php renderRows($naive, false); ?>
        </section>
        <section aria-labelledby="normalized-heading">
            <h2 id="normalized-heading">Normalized search</h2>
            <p class="count"><?= count($normalized['results']) ?> result<?= count($normalized['results']) === 1 ? '' : 's' ?></p>
            <?php renderRows($normalized['results'], true); ?>
        </section>
    </div>
</main>
</body>
</html>

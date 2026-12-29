<?php
declare(strict_types=1);
require __DIR__ . '/../src/Normalizer.php';
use PartSearch\Normalizer;

// SAMPLE DATA. Public manufacturer part numbers, illustrative prices only.
$products = [
  ['C9500-16X-E', 'Cisco', 'Catalyst 9500 16-port 10G switch, Network Essentials', 16, 0, 8495.00, 4299.00, ['C9500-16X-E=', 'C9500-16X-E-WS']],
  ['C9500-16X-A', 'Cisco', 'Catalyst 9500 16-port 10G switch, Network Advantage', 16, 0, 10495.00, 5499.00, ['C9500-16X-A=']],
  ['C9500-24Y4C-E', 'Cisco', 'Catalyst 9500 24-port 25G switch, Network Essentials', 24, 0, 12995.00, null, ['C9500-24Y4C-E=']],
  ['C9500-48Y4C-A', 'Cisco', 'Catalyst 9500 48-port 25G switch, Network Advantage', 48, 0, 18995.00, 9750.00, []],
  ['C9300-48P-E', 'Cisco', 'Catalyst 9300 48-port PoE+ switch, Network Essentials', 48, 1, 5295.00, 2649.00, ['C9300-48P-E=', 'C9300-48P-E-WS']],
  ['C9300-48P-A', 'Cisco', 'Catalyst 9300 48-port PoE+ switch, Network Advantage', 48, 1, 6495.00, null, ['C9300-48P-A=']],
  ['C9300-24T-A', 'Cisco', 'Catalyst 9300 24-port data switch, Network Advantage', 24, 0, 3895.00, 1899.00, []],
  ['C9300-24P-E', 'Cisco', 'Catalyst 9300 24-port PoE+ switch, Network Essentials', 24, 1, 3595.00, 1749.00, ['C9300-24P-E=']],
  ['C9300-48T-E', 'Cisco', 'Catalyst 9300 48-port data switch, Network Essentials', 48, 0, 4495.00, null, []],
  ['C9200L-48P-4G-E', 'Cisco', 'Catalyst 9200L 48-port PoE+ switch, Network Essentials', 48, 1, 3195.00, 1495.00, ['C9200L-48P-4G-E=']],
  ['C9200L-24P-4G-E', 'Cisco', 'Catalyst 9200L 24-port PoE+ switch, Network Essentials', 24, 1, 2195.00, null, []],
  ['C9200L-48T-4G-E', 'Cisco', 'Catalyst 9200L 48-port data switch, Network Essentials', 48, 0, 2495.00, 1199.00, []],
  ['WS-C2960X-48FPD-L', 'Cisco', 'Catalyst 2960-X 48-port PoE+ switch, LAN Base', 48, 1, 2895.00, 899.00, ['WS-C2960X-48FPD-L=']],
  ['WS-C2960X-24PS-L', 'Cisco', 'Catalyst 2960-X 24-port PoE+ switch, LAN Base', 24, 1, 1795.00, 549.00, []],
  ['WS-C3850-48P-S', 'Cisco', 'Catalyst 3850 48-port PoE+ switch, IP Base', 48, 1, null, 1099.00, ['WS-C3850-48P-S=']],
  ['N9K-C93180YC-FX', 'Cisco', 'Nexus 9300 48-port 25G switch', 48, 0, 11495.00, 5899.00, ['N9K-C93180YC-FX=']],
  ['N9K-C9336C-FX2', 'Cisco', 'Nexus 9300 36-port 100G switch', 36, 0, 15995.00, null, []],
  ['ISR4331/K9', 'Cisco', 'ISR 4331 integrated services router', 3, 0, 2295.00, 995.00, ['ISR4331-K9', 'ISR4331/K9=']],
  ['ISR4321/K9', 'Cisco', 'ISR 4321 integrated services router', 2, 0, 1395.00, null, ['ISR4321-K9']],
  ['C1111-8P', 'Cisco', 'ISR 1100 8-port router with PoE', 8, 1, 1095.00, 499.00, []],
  ['ASR1001-X', 'Cisco', 'ASR 1001-X aggregation services router', 6, 0, 13995.00, 6499.00, ['ASR1001-X=']],
  ['EX4300-48P', 'Juniper', 'EX4300 48-port PoE+ switch', 48, 1, 4795.00, 1995.00, ['EX4300-48P-TAA']],
  ['EX3400-24P', 'Juniper', 'EX3400 24-port PoE+ switch', 24, 1, 2295.00, null, []],
  ['DCS-7050SX3-48YC8-F', 'Arista', '7050SX3 48-port 10G switch, front-to-rear airflow', 48, 0, 9995.00, 4750.00, []],
  ['JL256A', 'Aruba', 'Aruba 2930F 48-port PoE+ switch', 48, 1, 2695.00, 1295.00, ['JL256A#ABA']],
  ['JL254A', 'Aruba', 'Aruba 2930F 48-port switch', 48, 0, 2195.00, null, []],
];

$q = fn (string $s): string => "'" . str_replace("'", "''", $s) . "'";
$out = "-- SAMPLE DATA for the part-number search demo.\n";
$out .= "-- Part numbers are public manufacturer identifiers. Prices are illustrative and not real quotes.\n";
$out .= "-- Normalized keys: uppercase, letters and digits only. Confusable keys also fold O to 0 and I/L to 1.\n\n";
$id = 0;
$aliasRows = [];
$rows = [];
foreach ($products as [$part, $brand, $title, $ports, $poe, $new, $refurb, $aliases]) {
  foreach (['new' => $new, 'refurbished' => $refurb] as $cond => $price) {
    if ($price === null) continue;
    $id++;
    $rows[] = sprintf("(%d, %s, %s, %s, %s, %s, '%s', %.2f, %d, %d)", $id, $q($part), $q(Normalizer::normalize($part)), $q(Normalizer::confusableKey($part)), $q($brand), $q($title), $cond, $price, $ports, $poe);
    foreach ($aliases as $a) {
      $aliasRows[] = sprintf("(%d, %s, %s, %s)", $id, $q($a), $q(Normalizer::normalize($a)), $q(Normalizer::confusableKey($a)));
    }
  }
}
$out .= "INSERT INTO products (id, part_number, normalized_part_number, confusable_part_number, brand, title, `condition`, price, ports, poe) VALUES\n" . implode(",\n", $rows) . ";\n\n";
$out .= "INSERT INTO part_aliases (product_id, alias, normalized_alias, confusable_alias) VALUES\n" . implode(",\n", $aliasRows) . ";\n";
file_put_contents(__DIR__ . '/seed.sql', $out);
echo count($products), " models, ", count($rows), " rows, ", count($aliasRows), " aliases\n";

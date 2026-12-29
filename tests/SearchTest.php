<?php

declare(strict_types=1);

namespace PartSearch\Tests;

use mysqli;
use PartSearch\Database;
use PartSearch\Filters;
use PartSearch\NaiveSearch;
use PartSearch\NormalizedSearch;
use PartSearch\Normalizer;
use PartSearch\QueryParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SearchTest extends TestCase
{
    private mysqli $db;
    private NormalizedSearch $normalized;
    private NaiveSearch $naive;

    protected function setUp(): void
    {
        $this->db = Database::connect();
        $this->normalized = new NormalizedSearch($this->db);
        $this->naive = new NaiveSearch($this->db);
    }

    protected function tearDown(): void
    {
        $this->db->close();
    }

    /** @return list<array<string, mixed>> */
    private function search(string $query, ?Filters $filters = null): array
    {
        return $this->normalized->search($query, $filters ?? new Filters())['results'];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<string>
     */
    private static function parts(array $rows): array
    {
        return array_map(static fn (array $r): string => $r['part_number'] . ' (' . $r['condition'] . ')', $rows);
    }

    /** @return iterable<string, array{string}> */
    public static function punctuationVariants(): iterable
    {
        yield 'as printed' => ['C9500-16X-E'];
        yield 'spaces' => ['C9500 16X E'];
        yield 'no punctuation, lowercase' => ['c950016xe'];
        yield 'no punctuation, uppercase' => ['C950016XE'];
    }

    #[DataProvider('punctuationVariants')]
    public function testPunctuationVariantsReturnTheSameExactProductFirst(string $query): void
    {
        $results = $this->search($query);

        $this->assertNotEmpty($results);
        $this->assertSame('C9500-16X-E', $results[0]['part_number']);
        $this->assertSame(NormalizedSearch::TIER_EXACT, $results[0]['match_tier']);

        $exact = array_values(array_filter($results, static fn (array $r): bool => $r['match_tier'] === NormalizedSearch::TIER_EXACT));
        $this->assertSame(['C9500-16X-E (new)', 'C9500-16X-E (refurbished)'], self::parts($exact));
    }

    public function testAdvantageVariantIsNotAnExactMatchForEssentials(): void
    {
        $results = $this->search('C9500-16X-E');
        $this->assertSame('C9500-16X-E', $results[0]['part_number']);

        foreach ($results as $row) {
            if ($row['part_number'] === 'C9500-16X-A') {
                $this->assertNotSame(NormalizedSearch::TIER_EXACT, $row['match_tier'], 'C9500-16X-A must not be exact for C9500-16X-E');
            }
        }

        $reverse = $this->search('C950016XA');
        $this->assertSame('C9500-16X-A', $reverse[0]['part_number']);
        $this->assertSame(NormalizedSearch::TIER_EXACT, $reverse[0]['match_tier']);
        foreach ($reverse as $row) {
            if ($row['part_number'] === 'C9500-16X-E') {
                $this->assertNotSame(NormalizedSearch::TIER_EXACT, $row['match_tier'], 'C9500-16X-E must not be exact for C9500-16X-A');
            }
        }
    }

    public function testNormalizationKeepsLettersThatDistinguishVariants(): void
    {
        $this->assertSame('C950016XE', Normalizer::normalize('C9500-16X-E'));
        $this->assertSame('C950016XA', Normalizer::normalize('c9500 16x a'));
        $this->assertNotSame(Normalizer::normalize('C9500-16X-E'), Normalizer::normalize('C9500-16X-A'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function aliases(): iterable
    {
        yield 'spare suffix' => ['C9500-16X-E=', 'C9500-16X-E'];
        yield 'wholesale suffix' => ['C9500-16X-E-WS', 'C9500-16X-E'];
        yield 'slash in router sku' => ['ISR4331K9', 'ISR4331/K9'];
        yield 'regional suffix' => ['JL256A#ABA', 'JL256A'];
    }

    #[DataProvider('aliases')]
    public function testAliasResolvesToItsProductAsAnExactMatch(string $alias, string $expected): void
    {
        $results = $this->search($alias);

        $this->assertNotEmpty($results);
        $this->assertSame($expected, $results[0]['part_number']);
        $this->assertSame(NormalizedSearch::TIER_EXACT, $results[0]['match_tier']);
    }

    public function testAliasThatDiffersFromThePartNumberIsReportedAsAnAliasMatch(): void
    {
        $results = $this->search('JL256A#ABA');

        $this->assertSame('Exact match on alias', $results[0]['match_label']);
        $this->assertSame('JL256A#ABA', $results[0]['matched_alias']);
    }

    public function testNaiveLikeSearchFindsNothingWhenPunctuationIsDropped(): void
    {
        $this->assertCount(2, $this->naive->search('C9500-16X-E', new Filters()));
        $this->assertSame([], $this->naive->search('C950016XE', new Filters()));
        $this->assertSame([], $this->naive->search('C9500 16X E', new Filters()));
    }

    public function testNaiveLikeTreatsWildcardsAsLiteralCharacters(): void
    {
        $this->assertSame([], $this->naive->search('%', new Filters()));
        $this->assertSame([], $this->naive->search('_', new Filters()));
    }

    public function testSpecQueryReturnsOnly48PortPoeProducts(): void
    {
        $results = $this->search('48 port PoE');

        $this->assertNotEmpty($results);
        foreach ($results as $row) {
            $this->assertSame(48, (int) $row['ports'], $row['part_number']);
            $this->assertSame(1, (int) $row['poe'], $row['part_number']);
        }

        $parts = array_unique(array_column($results, 'part_number'));
        $this->assertContains('C9300-48P-E', $parts);
        $this->assertNotContains('C9300-48T-E', $parts, '48-port non-PoE switch should be excluded');
        $this->assertNotContains('C9300-24P-E', $parts, '24-port PoE switch should be excluded');
    }

    public function testSpecQueryCombinesWithPartNumberText(): void
    {
        $results = $this->search('C9300 48 port');

        $this->assertNotEmpty($results);
        foreach ($results as $row) {
            $this->assertSame(48, (int) $row['ports']);
            $this->assertStringStartsWith('C9300', $row['part_number']);
        }
        $this->assertContains('C9300-48T-E', array_column($results, 'part_number'));
    }

    public function testQueryParserExtractsPortsAndPoe(): void
    {
        $this->assertSame(['text' => '', 'ports' => 48, 'poe' => true], QueryParser::parse('48 port PoE'));
        $this->assertSame(['text' => '', 'ports' => 24, 'poe' => true], QueryParser::parse('24-port PoE+'));
        $this->assertSame(['text' => 'C9300', 'ports' => 48, 'poe' => null], QueryParser::parse('C9300 48 port'));
        $this->assertSame(['text' => 'C9500-16X-E', 'ports' => null, 'poe' => null], QueryParser::parse('C9500-16X-E'));
    }

    public function testFiltersNarrowResults(): void
    {
        $refurbished = $this->search('C9500', new Filters(condition: 'refurbished'));
        $this->assertNotEmpty($refurbished);
        foreach ($refurbished as $row) {
            $this->assertSame('refurbished', $row['condition']);
        }

        $juniper = $this->search('', new Filters(brand: 'Juniper'));
        $this->assertNotEmpty($juniper);
        foreach ($juniper as $row) {
            $this->assertSame('Juniper', $row['brand']);
        }

        $ports24 = $this->search('', new Filters(ports: 24));
        $this->assertNotEmpty($ports24);
        foreach ($ports24 as $row) {
            $this->assertSame(24, (int) $row['ports']);
        }
    }

    public function testResultsAreGroupedByConditionWithinEachMatchTier(): void
    {
        $results = $this->search('C950016XE');
        $this->assertGreaterThan(2, count($results));

        $closed = [];
        $previous = null;
        foreach ($results as $row) {
            $key = $row['match_tier'] . '|' . $row['condition'];
            if ($previous !== null && $key !== $previous) {
                $closed[$previous] = true;
                $this->assertArrayNotHasKey($key, $closed, 'Group ' . $key . ' is split');
            }
            $previous = $key;
        }

        $this->assertSame('new', $results[0]['condition']);
        $this->assertSame('refurbished', $results[1]['condition']);
    }

    public function testExactMatchesRankBeforeWeakerMatches(): void
    {
        $results = $this->search('C950016XE');

        $tiers = array_map('intval', array_column($results, 'match_tier'));
        $sorted = $tiers;
        sort($sorted);
        $this->assertSame($sorted, $tiers, 'Tiers should be non-decreasing');
        $this->assertSame(NormalizedSearch::TIER_EXACT, $tiers[0]);
        $this->assertGreaterThan(NormalizedSearch::TIER_EXACT, $tiers[count($tiers) - 1]);
    }

    public function testLetterOTypedForZeroFindsTheProductButIsNotExact(): void
    {
        $results = $this->search('C95O016XE');

        $this->assertNotEmpty($results);
        $this->assertSame('C9500-16X-E', $results[0]['part_number']);
        $this->assertSame(NormalizedSearch::TIER_SIMILAR, $results[0]['match_tier']);
        $this->assertSame('Similar (0/O or 1/I mix-up)', $results[0]['match_label']);
        $this->assertNull($results[0]['matched_alias'], 'The part number itself matched, so no alias should be reported');

        foreach ($results as $row) {
            $this->assertNotSame(NormalizedSearch::TIER_EXACT, $row['match_tier']);
        }
    }

    public function testConfusableFoldingDoesNotMergeDifferentProducts(): void
    {
        // Folding only maps O to 0 and I/L to 1, so A and E variants keep different keys.
        $this->assertNotSame(Normalizer::confusableKey('C9500-16X-A'), Normalizer::confusableKey('C9500-16X-E'));
    }
}

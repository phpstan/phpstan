<?php declare(strict_types = 1);

namespace App\Tests\Unit\Traffic;

use App\Traffic\Dimension;
use App\Traffic\Interval;
use App\Traffic\Period;
use App\Traffic\TrafficCounter;
use App\Traffic\TrafficCounts;
use App\Traffic\TrafficRow;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrafficCounter::class)]
#[UsesClass(Interval::class)]
#[UsesClass(Period::class)]
#[UsesClass(TrafficCounts::class)]
#[UsesClass(TrafficRow::class)]
final class TrafficCounterTest extends TestCase
{
    public function testSortsRowsIntoCounts(): void
    {
        $counts = TrafficCounter::count(self::threeDays(), [
            new TrafficRow(Dimension::Pages, '/try', 0, 5),
            new TrafficRow(Dimension::Series, 'people', 2, 7),
            new TrafficRow(Dimension::Series, 'scripts', 1, 3),
            new TrafficRow(Dimension::Series, 'people', 0, 4),
            new TrafficRow(Dimension::Bots, 'scripts', 0, 3),
            new TrafficRow(Dimension::Pages, '/', 0, 6),
            new TrafficRow(Dimension::MissingPages, '/nothing', 0, 1),
            new TrafficRow(Dimension::Referrers, '', 0, 8),
            new TrafficRow(Dimension::Countries, 'CZ', 0, 9),
            new TrafficRow(Dimension::Formats, 'html', 0, 10),
        ]);

        self::assertEquals(new TrafficCounts(
            ['people' => [4, 0, 7], 'scripts' => [0, 3, 0]],
            ['scripts' => 3],
            ['/try' => 5, '/' => 6],
            ['/nothing' => 1],
            ['' => 8],
            ['CZ' => 9],
            ['html' => 10],
        ), $counts);
    }

    public function testNothingWasRequested(): void
    {
        self::assertEquals(new TrafficCounts(), TrafficCounter::count(self::threeDays(), []));
    }

    private static function threeDays(): Period
    {
        return Period::ofDays(new DateTimeImmutable('2026-12-01 UTC'), new DateTimeImmutable('2026-12-03 UTC'), new DateTimeImmutable('2027-01-02 UTC'));
    }
}

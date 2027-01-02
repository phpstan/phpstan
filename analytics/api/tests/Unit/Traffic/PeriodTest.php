<?php declare(strict_types = 1);

namespace App\Tests\Unit\Traffic;

use App\Traffic\Comparison;
use App\Traffic\Interval;
use App\Traffic\Period;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Period::class)]
#[CoversClass(Interval::class)]
final class PeriodTest extends TestCase
{
    #[DataProvider('periods')]
    public function testEndsWithTheLastFinishedHour(string $from, string $to, string $now, string $expectedEnd): void
    {
        $period = self::period($from, $to, $now);

        self::assertSame($from . ' 00:00', $period->start->format('Y-m-d H:i'));
        self::assertSame($expectedEnd, $period->end->format('Y-m-d H:i'));
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function periods(): iterable
    {
        yield 'over' => ['2026-12-01', '2026-12-03', '2027-01-02 11:42:10', '2026-12-04 00:00'];
        yield 'ends today' => ['2026-12-31', '2027-01-02', '2027-01-02 11:42:10', '2027-01-02 11:00'];
        yield 'yesterday, right after midnight' => ['2027-01-01', '2027-01-01', '2027-01-02 00:00:00', '2027-01-02 00:00'];
        yield 'today, before the first hour is over' => ['2027-01-02', '2027-01-02', '2027-01-02 00:59:59', '2027-01-02 00:00'];
        yield 'in the future' => ['2027-01-05', '2027-01-06', '2027-01-02 11:42:10', '2027-01-05 00:00'];
        yield 'now in another time zone' => ['2027-01-02', '2027-01-02', '2027-01-02 01:30:00 +02:00', '2027-01-02 00:00'];
        yield 'now with another offset in minutes' => ['2027-01-02', '2027-01-02', '2027-01-02 11:10:00 +05:30', '2027-01-02 05:00'];
    }

    #[DataProvider('comparisons')]
    public function testComparesTheSameLength(string $from, string $to, Comparison $comparison, string $expectedStart, string $expectedEnd): void
    {
        $compared = self::period($from, $to, '2027-01-02 11:42:10')->comparedTo($comparison);

        self::assertNotNull($compared);
        self::assertSame($expectedStart, $compared->start->format('Y-m-d H:i'));
        self::assertSame($expectedEnd, $compared->end->format('Y-m-d H:i'));
    }

    /** @return iterable<string, array{string, string, Comparison, string, string}> */
    public static function comparisons(): iterable
    {
        yield 'previous days' => ['2026-12-10', '2026-12-12', Comparison::PreviousPeriod, '2026-12-07 00:00', '2026-12-10 00:00'];
        yield 'the same hours of yesterday' => ['2027-01-02', '2027-01-02', Comparison::PreviousPeriod, '2027-01-01 00:00', '2027-01-01 11:00'];
        yield 'an unfinished week' => ['2026-12-27', '2027-01-02', Comparison::PreviousPeriod, '2026-12-20 00:00', '2026-12-26 11:00'];
        yield 'previous year' => ['2026-12-10', '2026-12-12', Comparison::PreviousYear, '2025-12-10 00:00', '2025-12-13 00:00'];
        yield 'as many days as in a leap year' => ['2024-02-01', '2024-03-01', Comparison::PreviousYear, '2023-02-01 00:00', '2023-03-03 00:00'];
    }

    public function testComparesWithNothing(): void
    {
        self::assertNull(self::period('2026-12-10', '2026-12-12')->comparedTo(Comparison::None));
    }

    #[DataProvider('intervals')]
    public function testSplitsIntoIntervals(string $from, string $to, Interval $interval, int $count, string $second, string $last): void
    {
        $period = self::period($from, $to);
        $starts = $period->intervalStarts();

        self::assertSame($interval, $period->interval());
        self::assertCount($count, $starts);
        self::assertEquals($period->start, $starts[0]);
        self::assertSame($second, $starts[1]->format('Y-m-d H:i'));
        self::assertSame($last, $starts[$count - 1]->format('Y-m-d H:i'));
    }

    /** @return iterable<string, array{string, string, Interval, int, string, string}> */
    public static function intervals(): iterable
    {
        yield 'two days by hours' => ['2026-12-01', '2026-12-02', Interval::Hour, 48, '2026-12-01 01:00', '2026-12-02 23:00'];
        yield 'three days by days' => ['2026-12-01', '2026-12-03', Interval::Day, 3, '2026-12-02 00:00', '2026-12-03 00:00'];
        yield 'an unfinished day' => ['2027-01-01', '2027-01-02', Interval::Hour, 35, '2027-01-01 01:00', '2027-01-02 10:00'];
        yield '92 days by days' => ['2026-09-01', '2026-12-01', Interval::Day, 92, '2026-09-02 00:00', '2026-12-01 00:00'];
        yield '93 days by weeks from the first day' => ['2026-09-01', '2026-12-02', Interval::Week, 14, '2026-09-08 00:00', '2026-12-01 00:00'];
    }

    /** An unfinished period still has the intervals of a whole one, and so does the compared one. */
    public function testComparedPeriodHasTheSameIntervals(): void
    {
        $period = self::period('2026-12-31', '2027-01-02', '2027-01-01 00:30');
        $compared = $period->comparedTo(Comparison::PreviousPeriod);

        self::assertNotNull($compared);
        self::assertSame(Interval::Day, $period->interval());
        self::assertSame(Interval::Day, $compared->interval());
        self::assertSameSize($period->intervalStarts(), $compared->intervalStarts());
    }

    private static function period(string $from, string $to, string $now = '2027-01-02 11:42:10'): Period
    {
        $utc = new DateTimeZone('UTC');

        return Period::ofDays(new DateTimeImmutable($from, $utc), new DateTimeImmutable($to, $utc), new DateTimeImmutable($now, $utc));
    }
}

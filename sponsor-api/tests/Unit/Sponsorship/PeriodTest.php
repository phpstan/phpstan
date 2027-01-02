<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsorship\Period;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Period::class)]
final class PeriodTest extends TestCase
{
    #[TestWith(['2026-12-28', '2027-12-28', 365])]
    #[TestWith(['2027-12-28', '2028-12-28', 366], 'leap year')]
    #[TestWith(['2028-02-29', '2029-02-28', 365], 'leap day')]
    public function testYearFrom(string $start, string $end, int $days): void
    {
        $year = Period::yearFrom(new DateTimeImmutable($start));

        self::assertEquals(new Period(new DateTimeImmutable($start), new DateTimeImmutable($end)), $year);
        self::assertSame($days, $year->days());
    }

    #[TestWith(['2027-01-16T10:20:30Z', '2027-01-16T00:00:00Z'], 'from midnight')]
    #[TestWith(['2027-01-16T00:30:00+01:00', '2027-01-15T00:00:00Z'], 'midnight is in UTC')]
    #[TestWith(['2027-01-01T18:00:00Z', '2027-01-01T12:00:00Z'], 'never before the period')]
    public function testChangeCountsFrom(string $now, string $expected): void
    {
        $period = new Period(new DateTimeImmutable('2027-01-01T12:00:00Z'), new DateTimeImmutable('2027-02-01T12:00:00Z'));

        self::assertEquals(new DateTimeImmutable($expected), $period->changeCountsFrom(new DateTimeImmutable($now)));
    }
}

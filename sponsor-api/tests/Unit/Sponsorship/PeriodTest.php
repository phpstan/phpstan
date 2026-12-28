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
    #[TestWith(['2027-01-16T10:20:30Z', '2027-01-16T00:00:00Z'], 'from midnight')]
    #[TestWith(['2027-01-16T00:30:00+01:00', '2027-01-15T00:00:00Z'], 'midnight is in UTC')]
    #[TestWith(['2027-01-01T18:00:00Z', '2027-01-01T12:00:00Z'], 'never before the period')]
    public function testChangeCountsFrom(string $now, string $expected): void
    {
        $period = new Period(new DateTimeImmutable('2027-01-01T12:00:00Z'), new DateTimeImmutable('2027-02-01T12:00:00Z'));

        self::assertEquals(new DateTimeImmutable($expected), $period->changeCountsFrom(new DateTimeImmutable($now)));
    }
}

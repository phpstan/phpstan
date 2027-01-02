<?php declare(strict_types = 1);

namespace App\Report;

use App\Traffic\Period;
use DateTimeImmutable;

final readonly class PeriodResponse
{
    /** @param list<DateTimeImmutable> $intervalStarts */
    private function __construct(
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public array $intervalStarts,
    ) {
    }

    public static function of(Period $period): self
    {
        return new self($period->start, $period->end, $period->intervalStarts());
    }
}

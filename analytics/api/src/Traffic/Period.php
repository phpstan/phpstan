<?php declare(strict_types = 1);

namespace App\Traffic;

use DateTimeImmutable;

/** Whole hours in UTC, as in the access logs. The end is not a part of the period. */
final readonly class Period
{
    private const int SECONDS_IN_HOUR = 3600;

    private function __construct(
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        private int $days,
    ) {
    }

    /** Both days are included, but only up to the last hour that is over. */
    public static function ofDays(DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $now): self
    {
        $lastHour = $now->setTimezone($from->getTimezone());
        $lastHour = $lastHour->setTime((int) $lastHour->format('G'), 0);

        return new self(
            $from,
            max($from, min($to->modify('+1 day'), $lastHour)),
            $from->diff($to)->days + 1,
        );
    }

    /** As long as this one, so that an unfinished day is compared only with the same hours. */
    public function comparedTo(Comparison $comparison): ?self
    {
        $start = match ($comparison) {
            Comparison::PreviousPeriod => $this->start->modify(sprintf('-%d days', $this->days)),
            Comparison::PreviousYear => $this->start->modify('-1 year'),
            Comparison::None => null,
        };

        return $start === null ? null : new self($start, $start->modify(sprintf('+%d hours', $this->hours())), $this->days);
    }

    public function interval(): Interval
    {
        return Interval::forDays($this->days);
    }

    /** @return list<DateTimeImmutable> Weeks start on the first day of the period, so that they line up with the compared one. */
    public function intervalStarts(): array
    {
        $starts = [];
        for ($start = $this->start; $start < $this->end; $start = $start->modify(sprintf('+%d hours', $this->interval()->hours()))) {
            $starts[] = $start;
        }

        return $starts;
    }

    private function hours(): int
    {
        return intdiv($this->end->getTimestamp() - $this->start->getTimestamp(), self::SECONDS_IN_HOUR);
    }
}

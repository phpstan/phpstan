<?php declare(strict_types = 1);

namespace App\Sponsorship;

use DateTimeImmutable;
use DateTimeZone;
use Patchlevel\Hydrator\Normalizer\ObjectNormalizer;

/** The time one payment covers. The next period starts at the moment this one ends. */
#[ObjectNormalizer]
final readonly class Period
{
    public function __construct(public DateTimeImmutable $start, public DateTimeImmutable $end)
    {
    }

    /**
     * When a change made now starts to count: at midnight UTC, so that the price the sponsor agrees to is still the same
     * when they pay it.
     */
    public function changeCountsFrom(DateTimeImmutable $now): DateTimeImmutable
    {
        return max($this->start, $now->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0));
    }

    public function toString(): string
    {
        return $this->start->format('F jS, Y') . ' - ' . $this->end->format('F jS, Y');
    }
}

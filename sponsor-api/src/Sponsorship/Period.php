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

    /** The year of an invoice for a bank transfer. One from 29 February ends on 28 February, when Fakturoid issues the next one. */
    public static function yearFrom(DateTimeImmutable $start): self
    {
        $end = $start->modify('+1 year');

        return new self($start, $end->format('d') === $start->format('d') ? $end : $end->modify('-1 day'));
    }

    public function days(): int
    {
        return $this->start->diff($this->end)->days;
    }

    public function toString(): string
    {
        return $this->start->format('F jS, Y') . ' - ' . $this->end->format('F jS, Y');
    }
}

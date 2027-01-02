<?php declare(strict_types = 1);

namespace App\Sponsorship;

use DateTimeImmutable;

/** What the sponsor is told about a change that waits for the renewal. */
final readonly class ScheduledChange
{
    /** @param int $number how many times a change has been scheduled so far */
    public function __construct(public Plan $plan, public DateTimeImmutable $startsOn, public int $number)
    {
    }
}

<?php declare(strict_types = 1);

namespace App\Sponsorship;

use DateTimeImmutable;

/** What the sponsor is told about the end of a sponsorship. */
final readonly class Ending
{
    /**
     * @param ?EndReason $reason null while it still runs until the last day
     * @param int $cancellation how many times it has been cancelled so far
     */
    public function __construct(public Tier $tier, public DateTimeImmutable $lastDay, public ?EndReason $reason, public int $cancellation)
    {
    }
}

<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** A renewal payment failed, or a bank transfer did not arrive in time. Without a next attempt, Stripe will not try again. */
#[Event('sponsorship.fell_overdue')]
final readonly class SponsorshipFellOverdue
{
    public function __construct(public ?DateTimeImmutable $nextAttempt)
    {
    }
}

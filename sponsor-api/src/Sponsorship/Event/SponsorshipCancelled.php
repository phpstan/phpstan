<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use App\Sponsorship\Initiator;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** The sponsorship will not renew. */
#[Event('sponsorship.cancelled')]
final readonly class SponsorshipCancelled
{
    public function __construct(public DateTimeImmutable $lastDay, public Initiator $by)
    {
    }
}

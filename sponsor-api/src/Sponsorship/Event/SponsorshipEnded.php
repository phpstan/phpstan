<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use App\Sponsorship\EndReason;
use Patchlevel\EventSourcing\Attribute\Event;

/** The sponsorship and its reward are over. */
#[Event('sponsorship.ended')]
final readonly class SponsorshipEnded
{
    public function __construct(public EndReason $reason)
    {
    }
}

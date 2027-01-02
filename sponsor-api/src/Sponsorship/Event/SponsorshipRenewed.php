<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use App\Sponsorship\Period;
use Patchlevel\EventSourcing\Attribute\Event;

/** A later payment arrived. */
#[Event('sponsorship.renewed')]
final readonly class SponsorshipRenewed
{
    public function __construct(public Period $period)
    {
    }
}

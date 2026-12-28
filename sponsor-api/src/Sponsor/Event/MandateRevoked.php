<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** A debit failed because the mandate was withdrawn. */
#[Event('sponsor.mandate_revoked')]
final readonly class MandateRevoked
{
    public function __construct(public string $mandateReference)
    {
    }
}

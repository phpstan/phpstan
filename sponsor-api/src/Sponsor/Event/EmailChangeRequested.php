<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use App\Sponsor\PersonalDataId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** A new address was entered and has to be confirmed. */
#[Event('sponsor.email_change_requested')]
final readonly class EmailChangeRequested
{
    public function __construct(public PersonalDataId $emailId, public string $linkHash, public DateTimeImmutable $expiresAt)
    {
    }
}

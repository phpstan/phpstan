<?php declare(strict_types = 1);

namespace App\Access\Event;

use App\Sponsor\SponsorId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

#[Event('access.signed_in')]
final readonly class SignedIn
{
    /** @param ?string $linkHash null when the email was confirmed in the form */
    public function __construct(public SponsorId $id, public ?string $linkHash, public string $sessionHash, public DateTimeImmutable $expiresAt)
    {
    }
}

<?php declare(strict_types = 1);

namespace App\Access\Event;

use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** Replaces the link sent before it. */
#[Event('access.sign_in_link_requested')]
final readonly class SignInLinkRequested
{
    public function __construct(public string $linkHash, public DateTimeImmutable $expiresAt)
    {
    }
}

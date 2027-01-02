<?php declare(strict_types = 1);

namespace App\Access\Event;

use Patchlevel\EventSourcing\Attribute\Event;

#[Event('access.signed_out')]
final readonly class SignedOut
{
    public function __construct(public string $sessionHash)
    {
    }
}

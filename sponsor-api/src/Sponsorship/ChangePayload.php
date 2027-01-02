<?php declare(strict_types = 1);

namespace App\Sponsorship;

/** What the sponsor chose in the portal. */
final readonly class ChangePayload
{
    /** @param ?int $expectedTotal euro cents with VAT to pay now, as the portal showed it. Null when the change waits for the renewal. */
    public function __construct(public Plan $plan, public ?int $expectedTotal)
    {
    }
}

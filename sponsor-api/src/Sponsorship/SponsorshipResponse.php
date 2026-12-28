<?php declare(strict_types = 1);

namespace App\Sponsorship;

use DateTimeImmutable;

final readonly class SponsorshipResponse
{
    /**
     * @param ?Plan $plan null for a one-time sponsorship
     * @param int $netPrice euro cents
     * @param ?Plan $scheduledPlan starts at the renewal
     * @param ?Collection $collection null for a one-time sponsorship
     */
    public function __construct(
        public ?Plan $plan,
        public int $netPrice,
        public SponsorshipStatus $status,
        public ?DateTimeImmutable $paidUntil,
        public ?Plan $scheduledPlan,
        public ?Collection $collection,
    )
    {
    }
}

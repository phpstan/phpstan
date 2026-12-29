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
     * @param bool $isDebitSent whether a SEPA debit is on its way
     * @param ?Plan $requestedPlan starts once its payment arrives
     * @param ?DateTimeImmutable $endedOn null while it has not ended
     */
    public function __construct(
        public ?Plan $plan,
        public int $netPrice,
        public SponsorshipStatus $status,
        public ?DateTimeImmutable $paidUntil,
        public ?Plan $scheduledPlan,
        public ?Collection $collection,
        public bool $isDebitSent,
        public ?Plan $requestedPlan,
        public ?DateTimeImmutable $endedOn,
    )
    {
    }
}

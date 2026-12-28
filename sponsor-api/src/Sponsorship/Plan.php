<?php declare(strict_types = 1);

namespace App\Sponsorship;

use Patchlevel\Hydrator\Normalizer\ObjectNormalizer;

#[ObjectNormalizer]
final readonly class Plan
{
    public function __construct(public Tier $tier, public Frequency $frequency)
    {
    }

    /** What one period costs, in euro cents without VAT. */
    public function price(): int
    {
        return $this->tier->monthlyPrice() * $this->frequency->months();
    }

    public function equals(self $other): bool
    {
        return $this->tier === $other->tier && $this->frequency === $other->frequency;
    }

    /**
     * An upgrade is charged and starts at once. Everything else waits for the next renewal, so that it needs no refund:
     * a lower tier, and any move from annual to monthly.
     */
    public function isUpgradeTo(self $new): bool
    {
        return !$this->equals($new)
            && $new->tier->monthlyPrice() >= $this->tier->monthlyPrice()
            && $new->frequency->months() >= $this->frequency->months();
    }
}

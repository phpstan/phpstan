<?php declare(strict_types = 1);

namespace App\Sponsorship;

use Patchlevel\Hydrator\Normalizer\ObjectNormalizer;

#[ObjectNormalizer]
final readonly class Plan
{
    /** @param int $price of one period, in euro cents without VAT */
    public function __construct(public Tier $tier, public Frequency $frequency, public int $price)
    {
    }

    /** Whether it can be chosen now: whole euros, from the price of the tier up to the next one. A sponsor may still have an older price. */
    public function isOffered(): bool
    {
        $months = $this->frequency->months();
        $next = $this->tier->next();

        return $this->price % 100 === 0
            && $this->price >= $this->tier->monthlyPrice() * $months
            && ($next === null ? $this->price <= Sponsorship::MAXIMUM_AMOUNT : $this->price < $next->monthlyPrice() * $months);
    }

    /** With the price of the tier when its own is no longer offered. */
    public function asOffered(): self
    {
        return $this->isOffered() ? $this : new self($this->tier, $this->frequency, $this->tier->monthlyPrice() * $this->frequency->months());
    }

    public function equals(self $other): bool
    {
        return $this->tier === $other->tier && $this->frequency === $other->frequency && $this->price === $other->price;
    }

    /**
     * An upgrade is charged and starts at once. Everything else waits for the next renewal, so that it needs no refund:
     * a lower price, and any move from annual to monthly.
     */
    public function isUpgradeTo(self $new): bool
    {
        return !$this->equals($new)
            && $new->price * $this->frequency->months() >= $this->price * $new->frequency->months()
            && $new->frequency->months() >= $this->frequency->months();
    }
}

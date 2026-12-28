<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsor\BillingDetails;
use LogicException;
use Symfony\Component\Validator\Constraints as Assert;

/** The submitted form: either a plan or a one-time amount. */
#[Assert\Expression('(this.plan === null) !== (this.oneTimeAmount === null)', message: 'Choose either a plan or a one-time amount.')]
#[Assert\Expression('!this.byTransfer or this.plan !== null', message: 'A one-time sponsorship cannot be paid by bank transfer.')]
final readonly class Signup
{
    /**
     * @param ?int $oneTimeAmount euro cents without VAT
     * @param int $expectedTotal euro cents with VAT, as the form showed it
     */
    public function __construct(
        #[Assert\Valid]
        public BillingDetails $billing,
        public ?Plan $plan,
        #[Assert\Range(min: Sponsorship::MINIMUM_ONE_TIME_AMOUNT, max: Sponsorship::MAXIMUM_ONE_TIME_AMOUNT)]
        #[Assert\DivisibleBy(100)]
        public ?int $oneTimeAmount,
        public int $expectedTotal,
        public bool $byTransfer,
    )
    {
    }

    /** Euro cents without VAT, for one period. */
    public function netAmount(): int
    {
        if ($this->plan !== null) {
            return $this->plan->price();
        }

        return $this->oneTimeAmount ?? throw new LogicException('Validation requires a plan or an amount.');
    }
}

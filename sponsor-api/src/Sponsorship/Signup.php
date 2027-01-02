<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Payment\PaymentMethodType;
use App\Sponsor\BillingDetails;
use LogicException;
use Symfony\Component\Validator\Constraints as Assert;

/** The submitted form: either a plan or a one-time amount. */
#[Assert\Expression('(this.plan === null) !== (this.oneTimeAmount === null)', message: 'Choose either a plan or a one-time amount.')]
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
        #[Assert\Range(min: Sponsorship::MINIMUM_ONE_TIME_AMOUNT, max: Sponsorship::MAXIMUM_AMOUNT)]
        #[Assert\DivisibleBy(100)]
        public ?int $oneTimeAmount,
        public int $expectedTotal,
        public PaymentMethodType $method,
    )
    {
    }

    /** Whether the chosen method can pay for this sponsorship in the country. */
    public function isMethodAvailable(): bool
    {
        return match ($this->method) {
            PaymentMethodType::Card => true,
            PaymentMethodType::SepaDebit => $this->plan !== null && SepaDebit::isAvailable($this->plan, $this->billing->country),
            PaymentMethodType::BankTransfer => $this->plan !== null && BankTransfer::isAvailable($this->plan, $this->billing->country),
        };
    }

    /** Euro cents without VAT, for one period. */
    public function netAmount(): int
    {
        if ($this->plan !== null) {
            return $this->plan->price;
        }

        return $this->oneTimeAmount ?? throw new LogicException('Validation requires a plan or an amount.');
    }
}

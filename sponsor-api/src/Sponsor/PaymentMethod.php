<?php declare(strict_types = 1);

namespace App\Sponsor;

use App\Payment\PaymentMethodType;
use Patchlevel\Hydrator\Normalizer\ObjectNormalizer;

#[ObjectNormalizer]
final readonly class PaymentMethod
{
    private function __construct(
        public string $stripeId,
        public PaymentMethodType $type,
        public string $lastFour,
        public ?string $brand,
        public ?int $expiryMonth,
        public ?int $expiryYear,
        public ?string $mandateReference,
    )
    {
    }

    public static function card(string $stripeId, string $brand, string $lastFour, int $expiryMonth, int $expiryYear): self
    {
        return new self($stripeId, PaymentMethodType::Card, $lastFour, $brand, $expiryMonth, $expiryYear, null);
    }

    /** Null for a SEPA debit. */
    public function toResponse(): ?PaymentMethodResponse
    {
        return $this->brand === null || $this->expiryMonth === null || $this->expiryYear === null
            ? null
            : new PaymentMethodResponse($this->brand, $this->lastFour, $this->expiryMonth, $this->expiryYear);
    }

    public static function sepaDebit(string $stripeId, string $lastFour, string $mandateReference): self
    {
        return new self($stripeId, PaymentMethodType::SepaDebit, $lastFour, null, null, null, $mandateReference);
    }
}

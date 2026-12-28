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
    )
    {
    }

    public static function card(string $stripeId, string $brand, string $lastFour, int $expiryMonth, int $expiryYear): self
    {
        return new self($stripeId, PaymentMethodType::Card, $lastFour, $brand, $expiryMonth, $expiryYear);
    }

    public function toResponse(): PaymentMethodResponse
    {
        return new PaymentMethodResponse($this->type, $this->lastFour, $this->brand, $this->expiryMonth, $this->expiryYear);
    }

    public static function sepaDebit(string $stripeId, string $lastFour): self
    {
        return new self($stripeId, PaymentMethodType::SepaDebit, $lastFour, null, null, null);
    }
}

<?php declare(strict_types = 1);

namespace App\Sponsor;

use App\Payment\PaymentMethodType;
use DateTimeImmutable;
use DateTimeZone;
use Patchlevel\Hydrator\Normalizer\ObjectNormalizer;

#[ObjectNormalizer]
final readonly class PaymentMethod
{
    /** By the names that Stripe uses. */
    private const array CARD_BRANDS = [
        'amex' => 'American Express',
        'diners' => 'Diners Club',
        'discover' => 'Discover',
        'jcb' => 'JCB',
        'mastercard' => 'Mastercard',
        'unionpay' => 'UnionPay',
        'visa' => 'Visa',
    ];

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

    public static function sepaDebit(string $stripeId, string $lastFour): self
    {
        return new self($stripeId, PaymentMethodType::SepaDebit, $lastFour, null, null, null);
    }

    public function label(): string
    {
        return $this->expiryMonth === null || $this->expiryYear === null
            ? sprintf('SEPA Direct Debit, IBAN ending %s', $this->lastFour)
            : sprintf('%s ending %s, expires %02d/%d', self::CARD_BRANDS[$this->brand ?? ''] ?? 'Card', $this->lastFour, $this->expiryMonth, $this->expiryYear);
    }

    public function toResponse(): PaymentMethodResponse
    {
        return new PaymentMethodResponse($this->type, $this->label());
    }

    /** A card is valid until the end of its month. */
    public function isExpired(DateTimeImmutable $at): bool
    {
        return $this->expiryMonth !== null && $this->expiryYear !== null
            && $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m') > sprintf('%d-%02d', $this->expiryYear, $this->expiryMonth);
    }
}

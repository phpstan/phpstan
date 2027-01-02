<?php declare(strict_types = 1);

namespace App\Tests\Unit\Stripe;

use App\Payment\PaymentMethodType;
use App\Sponsor\PaymentMethod;
use App\Sponsor\PaymentMethodResponse;
use App\Stripe\StripePaymentMethod;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Stripe\PaymentMethod as StripeObject;

#[CoversClass(StripePaymentMethod::class)]
#[CoversClass(PaymentMethod::class)]
final class StripePaymentMethodTest extends TestCase
{
    public function testCard(): void
    {
        $card = StripePaymentMethod::fromStripe(StripeObject::constructFrom([
            'id' => 'pm_1',
            'type' => 'card',
            'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 4, 'exp_year' => 2028],
        ]));

        self::assertEquals(PaymentMethod::card('pm_1', 'visa', '4242', 4, 2028), $card);
        self::assertEquals(new PaymentMethodResponse(PaymentMethodType::Card, 'Visa ending 4242, expires 04/2028'), $card?->toResponse());
    }

    public function testSepaDebit(): void
    {
        $debit = StripePaymentMethod::fromStripe(StripeObject::constructFrom(['id' => 'pm_2', 'type' => 'sepa_debit', 'sepa_debit' => ['last4' => '3000']]));

        self::assertEquals(PaymentMethod::sepaDebit('pm_2', '3000'), $debit);
        self::assertEquals(new PaymentMethodResponse(PaymentMethodType::SepaDebit, 'SEPA Direct Debit, IBAN ending 3000'), $debit?->toResponse());
    }

    #[TestWith(['mastercard', 'Mastercard ending 4242, expires 04/2028'])]
    #[TestWith(['cartes_bancaires', 'Card ending 4242, expires 04/2028'])]
    public function testBrand(string $brand, string $label): void
    {
        self::assertSame($label, PaymentMethod::card('pm_1', $brand, '4242', 4, 2028)->label());
    }

    #[TestWith(['2028-04-30T23:59:59Z', false])]
    #[TestWith(['2028-05-01T01:59:59+02:00', false])]
    #[TestWith(['2028-05-01T00:00:00Z', true])]
    #[TestWith(['2028-10-01T00:00:00Z', true])]
    #[TestWith(['2029-01-01T00:00:00Z', true])]
    public function testCardExpiresAfterItsMonth(string $at, bool $expected): void
    {
        self::assertSame($expected, PaymentMethod::card('pm_1', 'visa', '4242', 4, 2028)->isExpired(new DateTimeImmutable($at)));
        self::assertFalse(PaymentMethod::sepaDebit('pm_2', '3000')->isExpired(new DateTimeImmutable($at)));
    }

    public function testOffersNothingElse(): void
    {
        self::assertNull(StripePaymentMethod::fromStripe(StripeObject::constructFrom(['id' => 'pm_3', 'type' => 'link', 'link' => []])));
    }
}

<?php declare(strict_types = 1);

namespace App\Tests\Unit\Stripe;

use App\Sponsor\PaymentMethod;
use App\Sponsor\PaymentMethodResponse;
use App\Stripe\StripePaymentMethod;
use PHPUnit\Framework\Attributes\CoversClass;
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
        self::assertEquals(new PaymentMethodResponse('visa', '4242', 4, 2028), $card?->toResponse());
    }

    public function testSepaDebitIsNoCard(): void
    {
        self::assertNull(StripePaymentMethod::fromStripe(StripeObject::constructFrom(['id' => 'pm_2', 'type' => 'sepa_debit', 'card' => null])));
        self::assertNull(PaymentMethod::sepaDebit('pm_2', '3000', 'MANDATE')->toResponse());
    }
}

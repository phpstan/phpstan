<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use PHPUnit\Framework\Assert;
use Stripe\Charge;
use Stripe\PaymentIntent;
use Stripe\StripeClient;

/** Stripe's test IBANs. A debit from them arrives or fails within half a minute. */
final readonly class TestDebit
{
    public const string ARRIVES = 'DE89370400440532013000';
    public const string FAILS = 'DE62370400440532013001';
    /** Arrives, and the bank takes it back about a minute later. */
    public const string IS_DISPUTED = 'DE35370400440532013002';

    /**
     * What the browser confirms a payment or a setup with.
     *
     * @return array{
     *     payment_method_data: array{type: string, sepa_debit: array{iban: string}, billing_details: array{name: string, email: string}},
     *     mandate_data: array{customer_acceptance: array{type: string, online: array{ip_address: string, user_agent: string}}},
     * }
     */
    public static function confirmation(string $iban): array
    {
        return [
            'payment_method_data' => [
                'type' => 'sepa_debit',
                'sepa_debit' => ['iban' => $iban],
                'billing_details' => ['name' => 'Test', 'email' => 'test@example.com'],
            ],
            'mandate_data' => ['customer_acceptance' => ['type' => 'online', 'online' => ['ip_address' => '192.0.2.1', 'user_agent' => 'Test']]],
        ];
    }

    /** Waits until the bank answers. */
    public static function settle(StripeClient $stripe, string $paymentIntentId): Charge
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $payment = $stripe->paymentIntents->retrieve($paymentIntentId, ['expand' => ['latest_charge']]);
            if ($payment->status !== PaymentIntent::STATUS_PROCESSING) {
                Assert::assertInstanceOf(Charge::class, $payment->latest_charge);
                // Stripe updates the invoice a moment later
                sleep(3);

                return $payment->latest_charge;
            }

            sleep(1);
        }

        Assert::fail('The debit is still on its way.');
    }
}

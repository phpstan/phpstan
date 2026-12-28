<?php declare(strict_types = 1);

namespace App\Tests\Stripe;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\StripeClient;
use Stripe\WebhookSignature;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Signs up as the form does and pays with Stripe's test card. Only VIES is replaced. */
#[CoversNothing]
final class PaidSignupTest extends WebTestCase
{
    /**
     * @param ?array{tier: string, frequency: string} $plan
     * @param ?array{string, int} $interval
     * @param list<string> $events
     */
    #[DataProvider('signups')]
    public function testSignupIsPaid(string $country, ?string $vatId, ?array $plan, ?int $amount, int $total, ?array $interval, array $events): void
    {
        $client = self::createClient();
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient(new JsonMockResponse(['valid' => true, 'requestIdentifier' => 'WAPIAAAAY1'])));
        $connection = self::getContainer()->get(Connection::class);
        $connection->executeStatement('DELETE FROM event_store');
        $connection->executeStatement('DELETE FROM personal_data');

        $client->jsonRequest('POST', '/sponsorships', [
            'billing' => ['name' => 'Test', 'email' => 'test@example.com', 'street' => 'Street 1', 'city' => 'City', 'postalCode' => '10115', 'country' => $country, 'vatId' => $vatId],
            'plan' => $plan,
            'oneTimeAmount' => $amount,
            'expectedTotal' => $total,
        ]);
        self::assertResponseStatusCodeSame(201);
        $body = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsString($body['clientSecret']);

        $stripe = self::getContainer()->get(StripeClient::class);
        $payment = $stripe->paymentIntents->confirm(explode('_secret_', $body['clientSecret'])[0], [
            'payment_method' => 'pm_card_visa',
            'return_url' => 'https://phpstan.org/sponsor',
        ]);
        self::assertSame(['succeeded', $total, 'eur', ['card']], [$payment->status, $payment->amount_received, $payment->currency, $payment->payment_method_types]);

        self::assertSame($events, $connection->fetchFirstColumn('SELECT event_name FROM event_store ORDER BY recorded_on, id'));
        self::assertSame(1, $connection->fetchOne('SELECT COUNT(*) FROM personal_data'));
        self::assertSame(0, $connection->fetchOne("SELECT COUNT(*) FROM event_store WHERE event_payload::text LIKE '%test@example.com%'"));

        self::assertIsString($payment->customer);
        $subscription = $stripe->subscriptions->all(['customer' => $payment->customer])->first();
        $recurring = $subscription?->items->first()?->price->recurring;
        self::assertSame($interval, $recurring === null ? null : [$recurring->interval, $recurring->interval_count]);
        if ($subscription !== null) {
            self::assertSame('active', $subscription->status);
            self::assertNotNull($subscription->default_payment_method);
        }

        $invoices = $stripe->invoices->all(['customer' => $payment->customer]);
        $payload = json_encode(['object' => 'event', 'type' => 'invoice.paid', 'data' => ['object' => $invoices->first()]], JSON_THROW_ON_ERROR);
        foreach ([1, 2] as $delivery) {
            $client->request('POST', '/stripe/webhook', server: [
                'HTTP_STRIPE_SIGNATURE' => WebhookSignature::generateSignatureHeader($payload, 'whsec_missing'),
            ], content: $payload);
            self::assertResponseStatusCodeSame(204, 'delivery ' . $delivery);
        }

        self::assertSame(
            ['payment.requested', 'payment.succeeded', 'sponsorship.activated'],
            array_slice($connection->fetchFirstColumn('SELECT event_name FROM event_store ORDER BY id'), count($events)),
        );

        $stripe->customers->delete($payment->customer);
    }

    /** @return iterable<string, array{string, ?string, ?array{tier: string, frequency: string}, ?int, int, ?array{string, int}, list<string>}> */
    public static function signups(): iterable
    {
        $recurring = ['sponsor.registered', 'sponsorship.started', 'sponsor.stripe_customer_linked', 'sponsorship.stripe_subscription_linked'];

        yield 'Czech, monthly' => ['CZ', 'CZ12345678', ['tier' => 'individual-developer', 'frequency' => 'monthly'], null, 6_05, ['month', 1], $recurring];
        yield 'reverse charge, annual' => [
            'DE',
            'DE100',
            ['tier' => 'gold-company', 'frequency' => 'annual'],
            null,
            6000_00,
            ['month', 12],
            ['sponsor.registered', 'sponsor.vat_id_checked', 'sponsorship.started', 'sponsor.stripe_customer_linked', 'sponsorship.stripe_subscription_linked'],
        ];
        yield 'EU without a VAT ID, one-time' => ['SK', null, null, 50_00, 60_50, null, ['sponsor.registered', 'sponsorship.one_time_started', 'sponsor.stripe_customer_linked']];
        yield 'outside the EU, one-time' => ['US', null, null, 123_00, 123_00, null, ['sponsor.registered', 'sponsorship.one_time_started', 'sponsor.stripe_customer_linked']];
    }
}

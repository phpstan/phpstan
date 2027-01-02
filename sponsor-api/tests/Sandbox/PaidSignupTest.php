<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataRepository;
use App\Tests\TestAccount;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\Invoice;
use Stripe\StripeClient;
use Stripe\WebhookSignature;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Signs up as the form does and pays with Stripe's test card. Only VIES is replaced, and the webhook is sent by the test. */
#[CoversNothing]
final class PaidSignupTest extends WebTestCase
{
    /**
     * @param ?array{tier: string, frequency: string, price: int} $plan
     * @param ?array{string, int} $interval
     * @param list<string> $events
     * @param list<string> $tags
     */
    #[DataProvider('signups')]
    public function testSignupIsPaid(string $country, ?string $vatId, ?array $plan, ?int $amount, int $total, ?array $interval, array $events, array $tags): void
    {
        $client = self::createClient();
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient(new JsonMockResponse(['valid' => true, 'requestIdentifier' => 'WAPIAAAAY1'])));
        $connection = self::getContainer()->get(Connection::class);
        self::emptyDatabase($connection);
        $billing = ['name' => 'Test', 'email' => 'test@example.com', 'street' => 'Street 1', 'city' => 'City', 'postalCode' => '10115', 'country' => $country, 'vatId' => $vatId];
        $client->getCookieJar()->set(self::createAccount(new BillingDetails(...$billing))->session);

        $client->jsonRequest('POST', '/sponsorships', [
            'billing' => $billing,
            'plan' => $plan,
            'oneTimeAmount' => $amount,
            'expectedTotal' => $total,
            'method' => 'card',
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
            // the log of sent emails is not reset between the requests
            self::assertEmailCount(2);
        }

        self::assertSame(
            [
                'payment.requested', 'payment.succeeded', 'sponsorship.activated',
                'invoice.issued', 'invoice.settled', 'invoice.number_shared', 'invoice.pdf_stored', 'email.sent', 'email.sent',
            ],
            array_slice($connection->fetchFirstColumn('SELECT event_name FROM event_store ORDER BY id'), count($events)),
        );

        $stripeInvoice = $invoices->first();
        self::assertNotNull($stripeInvoice);
        $issued = FakturoidTestAccount::connect()->takeInvoices($stripeInvoice->id);
        self::assertCount(1, $issued);
        $invoice = $issued[0];
        self::assertSame(
            ['paid', 'EUR', (float) $total / 100, $tags],
            [$invoice['status'], $invoice['currency'], (float) $invoice['total'], $invoice['tags']],
        );
        self::assertSame($invoice['number'], $stripe->invoices->retrieve($stripeInvoice->id)->metadata['fakturoid_number'] ?? null);
        $storage = self::getContainer()->get('invoices.storage');
        $pdf = $storage->read($stripeInvoice->id . '.pdf');
        self::assertStringStartsWith('%PDF-', $pdf);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'test@example.com');
        self::assertSame($pdf, $email->getAttachments()[0]->getBody());

        $stripe->customers->delete($payment->customer);
    }

    public function testReturningSponsorKeepsTheirStripeCustomer(): void
    {
        $client = self::createClient();
        $connection = self::getContainer()->get(Connection::class);
        self::emptyDatabase($connection);
        $billing = ['name' => 'Test', 'email' => 'test@example.com', 'street' => 'Street 1', 'city' => 'City', 'postalCode' => '94105', 'country' => 'US', 'vatId' => null];
        $client->getCookieJar()->set(self::createAccount(new BillingDetails(...$billing))->session);

        foreach (['Street 1', 'Street 2'] as $street) {
            $client->jsonRequest('POST', '/sponsorships', ['billing' => ['street' => $street] + $billing, 'plan' => null, 'oneTimeAmount' => 50_00, 'expectedTotal' => 50_00, 'method' => 'card']);
            self::assertResponseStatusCodeSame(201);
        }

        self::assertSame(
            ['sponsor.registered', 'access.signed_in', 'sponsorship.one_time_started', 'sponsor.stripe_customer_linked', 'sponsor.billing_details_changed', 'sponsorship.one_time_started'],
            $connection->fetchFirstColumn('SELECT event_name FROM event_store ORDER BY id'),
        );
        $customerId = $connection->fetchOne("SELECT event_payload::json->>'stripeCustomerId' FROM event_store WHERE event_name = 'sponsor.stripe_customer_linked'");
        self::assertIsString($customerId);
        $stripe = self::getContainer()->get(StripeClient::class);
        self::assertSame('Street 2', $stripe->customers->retrieve($customerId)->address?->line1);
        self::assertCount(2, $stripe->invoices->all(['customer' => $customerId])->data);

        $client->jsonRequest('PUT', '/account/billing', ['street' => 'Street 3'] + $billing);
        self::assertResponseIsSuccessful();
        self::assertSame('Street 3', $stripe->customers->retrieve($customerId)->address->line1);
        $stripe->customers->delete($customerId);
    }

    public function testOneTimePaymentIsAbandonedAfterADay(): void
    {
        $client = self::createClient();
        $connection = self::getContainer()->get(Connection::class);
        self::emptyDatabase($connection);
        $billing = ['name' => 'Test', 'email' => 'test@example.com', 'street' => 'Street 1', 'city' => 'City', 'postalCode' => '94105', 'country' => 'US', 'vatId' => null];
        $client->getCookieJar()->set(self::createAccount(new BillingDetails(...$billing))->session);
        $client->jsonRequest('POST', '/sponsorships', ['billing' => $billing, 'plan' => null, 'oneTimeAmount' => 50_00, 'expectedTotal' => 50_00, 'method' => 'card']);
        self::assertResponseStatusCodeSame(201);
        self::assertNotNull(self::$kernel);
        $command = new CommandTester(new Application(self::$kernel)->find('app:one-time-payments:abandon'));
        $abandoned = "SELECT event_name FROM event_store WHERE event_name LIKE '%abandoned' ORDER BY id";

        try {
            Clock::set(new MockClock('+23 hours'));
            $command->execute([]);
            self::assertSame([], $connection->fetchFirstColumn($abandoned));

            Clock::set(new MockClock('+25 hours'));
            $command->execute([]);
            $command->execute([]);
            self::assertSame(['payment.abandoned', 'sponsorship.abandoned'], $connection->fetchFirstColumn($abandoned));
        } finally {
            Clock::set(new NativeClock());
        }

        $customerId = $connection->fetchOne("SELECT event_payload::json->>'stripeCustomerId' FROM event_store WHERE event_name = 'sponsor.stripe_customer_linked'");
        self::assertIsString($customerId);
        $stripe = self::getContainer()->get(StripeClient::class);
        self::assertSame(['void'], array_map(static fn (Invoice $invoice) => $invoice->status, $stripe->invoices->all(['customer' => $customerId])->data));
        $stripe->customers->delete($customerId);
    }

    private static function createAccount(BillingDetails $billing): TestAccount
    {
        $container = self::getContainer();

        return TestAccount::create($container->get('test.repository_manager'), $container->get(Transaction::class), $container->get(PersonalDataRepository::class), $billing);
    }

    private static function emptyDatabase(Connection $connection): void
    {
        foreach (['event_store', 'personal_data', 'portal_sponsorship', 'account', 'cache_items'] as $table) {
            $connection->executeStatement('DELETE FROM ' . $table);
        }
    }

    /** @return iterable<string, array{string, ?string, ?array{tier: string, frequency: string, price: int}, ?int, int, ?array{string, int}, list<string>, list<string>}> */
    public static function signups(): iterable
    {
        $recurring = ['sponsor.registered', 'access.signed_in', 'sponsorship.started', 'sponsor.stripe_customer_linked', 'sponsorship.stripe_subscription_linked'];

        yield 'Czech, monthly' => ['CZ', 'CZ12345678', ['tier' => 'individual-developer', 'frequency' => 'monthly', 'price' => 7_00], null, 8_47, ['month', 1], $recurring, ['phpstan-sponsorship', 'individual-developer', 'customer-cz']];
        yield 'reverse charge, annual' => [
            'DE',
            'DE100',
            ['tier' => 'gold-company', 'frequency' => 'annual', 'price' => 6000_00],
            null,
            6000_00,
            ['month', 12],
            ['sponsor.registered', 'access.signed_in', 'sponsor.vat_id_checked', 'sponsorship.started', 'sponsor.stripe_customer_linked', 'sponsorship.stripe_subscription_linked'],
            ['phpstan-sponsorship', 'gold-company', 'customer-eu', 'reverse-charge'],
        ];
        yield 'EU without a VAT ID, one-time' => ['SK', null, null, 50_00, 60_50, null, ['sponsor.registered', 'access.signed_in', 'sponsorship.one_time_started', 'sponsor.stripe_customer_linked'], ['phpstan-sponsorship', 'one-time', 'customer-eu']];
        yield 'outside the EU, one-time' => ['US', null, null, 123_00, 123_00, null, ['sponsor.registered', 'access.signed_in', 'sponsorship.one_time_started', 'sponsor.stripe_customer_linked'], ['phpstan-sponsorship', 'one-time', 'customer-non-eu']];
    }
}

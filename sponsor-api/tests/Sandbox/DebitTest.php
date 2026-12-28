<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataRepository;
use App\Sponsorship\Frequency;
use App\Sponsorship\Tier;
use App\Stripe\StripeSignupClient;
use App\Tests\TestAccount;
use App\Tests\TestPlan;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use Stripe\Invoice;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Stripe\WebhookSignature;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/** Pays by SEPA Direct Debit from Stripe's test IBANs, whose answer takes seconds instead of days. */
#[CoversNothing]
final class DebitTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const array BILLING = ['name' => 'Test', 'email' => 'test@example.com', 'street' => 'Street 1', 'city' => 'Berlin', 'postalCode' => '10115', 'country' => 'DE', 'vatId' => null];

    private KernelBrowser $client;

    private StripeClient $stripe;

    private Connection $connection;

    private FakturoidTestAccount $fakturoid;

    private ?ClockedSponsorship $sponsorship = null;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTPS' => 'on']);
        $this->client->disableReboot();
        $this->stripe = self::getContainer()->get(StripeClient::class);
        $this->connection = self::getContainer()->get(Connection::class);
        $this->fakturoid = FakturoidTestAccount::connect();
    }

    protected function tearDown(): void
    {
        $this->sponsorship?->delete();

        parent::tearDown();
    }

    public function testSignupAndUpgradeStartOnceTheDebitArrives(): void
    {
        [$payment, $customerId] = $this->signUp(TestDebit::ARRIVES);
        self::assertSame(['pending', true, 'small-team', null], $this->sponsorship());
        self::assertSame(['Your payment to PHPStan is on its way'], $this->sentEmails());
        $this->send('payment_intent.processing', $payment);
        self::assertCount(1, $this->sentEmails());

        $this->client->jsonRequest('POST', '/sponsorships', self::form());
        self::assertResponseStatusCodeSame(422, 'one sponsorship at a time');
        $this->client->request('POST', '/sponsorship/cancellation');
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('PUT', '/account/billing', ['country' => 'AT'] + self::BILLING);
        self::assertResponseStatusCodeSame(422);

        TestDebit::settle($this->stripe, $payment->id);
        [$first] = $this->invoices($customerId);
        $this->send('invoice.paid', $first);
        self::assertSame(['active', false, 'small-team', null], $this->sponsorship());
        self::assertSame(['Your payment to PHPStan is on its way', 'Thank you for sponsoring PHPStan'], $this->sentEmails());
        self::assertSame(['paid', 435.6], $this->takeInvoice($first));

        $subscription = $this->stripe->subscriptions->all(['customer' => $customerId])->first();
        self::assertNotNull($subscription);
        $this->send('customer.subscription.updated', $subscription);
        self::assertSame(['type' => 'sepa-debit', 'lastFour' => '3000', 'brand' => null, 'expiryMonth' => null, 'expiryYear' => null], $this->request('GET', '/account')['paymentMethod']);

        $this->client->request('GET', '/sponsorship/change/small-team/monthly/3000');
        self::assertResponseStatusCodeSame(422, 'monthly');
        $this->client->request('GET', '/sponsorship/change/gold-company/annual/826500');
        self::assertResponseStatusCodeSame(422, 'above the limit');
        self::assertNull($this->upgradeToBronze());
        self::assertSame(['active', true, 'small-team', 'bronze-company'], $this->sponsorship());
        $this->client->request('GET', '/sponsorship/change/silver-company/annual/360000');
        self::assertResponseStatusCodeSame(422, 'one change at a time');

        [$upgrade] = $this->invoices($customerId);
        TestDebit::settle($this->stripe, $this->payment($upgrade)->id);
        $this->send('invoice.paid', $upgrade);
        self::assertSame(['active', false, 'bronze-company', null], $this->sponsorship());
        self::assertSame(['paid', $upgrade->total / 100], $this->takeInvoice($upgrade));

        $this->stripe->customers->delete($customerId);
    }

    public function testSponsorshipDoesNotStartWhenTheFirstDebitFails(): void
    {
        [$payment, $customerId] = $this->signUp(TestDebit::FAILS);
        TestDebit::settle($this->stripe, $payment->id);
        [$invoice] = $this->invoices($customerId);
        $this->send('invoice.payment_failed', $invoice);
        $this->send('invoice.payment_failed', $invoice);

        self::assertSame(['abandoned', false, 'small-team', null], $this->sponsorship());
        self::assertSame(['Your payment to PHPStan is on its way', 'Your payment to PHPStan failed'], $this->sentEmails());
        self::assertSame('void', $this->invoices($customerId)[0]->status);
        self::assertSame([], $this->stripe->subscriptions->all(['customer' => $customerId])->data);

        $this->client->jsonRequest('POST', '/sponsorships', self::form());
        self::assertResponseStatusCodeSame(201, 'another attempt');
        $this->stripe->customers->delete($customerId);
    }

    public function testFailedUpgradeIsUndone(): void
    {
        $sponsorship = $this->startOnClock();
        self::assertNull($this->savePaymentMethod(TestDebit::FAILS)['due']);
        self::assertNull($this->upgradeToBronze());
        $upgrade = $sponsorship->payment();
        TestDebit::settle($this->stripe, $upgrade->id);
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());
        $sponsorship->send('invoice.payment_failed', $sponsorship->invoices()[0]);
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());

        self::assertSame(['active', false, 'small-team', null], $this->sponsorship());
        self::assertSame(['active', 360_00], [$sponsorship->subscription()->status, $sponsorship->subscription()->items->first()?->price->unit_amount]);
        self::assertSame('void', $sponsorship->invoices()[0]->status);
        self::assertSame('Your payment to PHPStan failed', array_last($this->sentEmails()));
        $this->fakturoid->takeInvoices($sponsorship->firstInvoice->id);
    }

    public function testFailedRenewalIsPaidFromAnotherAccountOrEndsAfterAMonth(): void
    {
        $sponsorship = $this->startOnClock();
        $this->savePaymentMethod(TestDebit::FAILS);

        $firstRenewal = $this->failRenewal($sponsorship);
        self::assertSame(['overdue', false, 'small-team', null], $this->sponsorship());
        self::assertSame(435_60, $this->savePaymentMethod(TestDebit::ARRIVES)['due']);
        self::assertSame(['overdue', true, 'small-team', null], $this->sponsorship());
        self::assertNull($this->savePaymentMethod(TestDebit::FAILS)['due'], 'the debit is on its way');
        TestDebit::settle($this->stripe, $sponsorship->payment()->id);
        $sponsorship->send('invoice.paid', $sponsorship->invoices()[0]);
        self::assertSame(['active', false, 'small-team', null], $this->sponsorship());

        $this->failRenewal($sponsorship);
        $dueOn = new DateTimeImmutable('@' . $sponsorship->invoices()[0]->created);
        $command = new CommandTester(new Application($this->client->getKernel())->find('app:renewals:end-unpaid'));
        self::mockTime($dueOn->modify('+29 days'));
        $command->execute([]);
        self::assertSame(['overdue', false, 'small-team', null], $this->sponsorship());
        self::mockTime($dueOn->modify('+31 days'));
        $command->execute([]);
        self::assertSame(['ended', false, 'small-team', null], $this->sponsorship());
        self::assertSame(['canceled', 'void'], [$sponsorship->subscription()->status, $sponsorship->invoices()[0]->status]);
        self::assertSame('Your PHPStan sponsorship has ended', array_last($this->sentEmails()));

        self::assertSame(['paid', 435.6], $this->takeInvoice($firstRenewal));
        $this->fakturoid->takeInvoices($sponsorship->firstInvoice->id);
    }

    private function failRenewal(ClockedSponsorship $sponsorship): Invoice
    {
        $sponsorship->moveTo(new DateTimeImmutable('@' . ($sponsorship->subscription()->items->first()->current_period_end ?? 0))->modify('+10 minutes'));
        [$draft] = $sponsorship->invoices();
        self::assertSame(['subscription_cycle', 'draft'], [$draft->billing_reason, $draft->status]);
        $sponsorship->send('invoice.created', $draft);
        $sponsorship->send('invoice.created', $draft);
        $sponsorship->send('payment_intent.processing', $sponsorship->payment());
        self::assertTrue($this->sponsorship()[1]);
        TestDebit::settle($this->stripe, $sponsorship->payment()->id);
        [$renewal] = $sponsorship->invoices();
        self::assertSame(['open', 1], [$renewal->status, $renewal->attempt_count]);
        $sponsorship->send('invoice.payment_failed', $renewal);
        self::assertSame('Your payment to PHPStan failed', array_last($this->sentEmails()));

        return $renewal;
    }

    private function startOnClock(): ClockedSponsorship
    {
        $container = self::getContainer();
        $this->sponsorship = $sponsorship = ClockedSponsorship::startAlone(
            $this->client,
            $this->stripe,
            $container->get(StripeSignupClient::class),
            $container->get('test.repository_manager'),
            $container->get(Transaction::class),
            $container->get(PersonalDataRepository::class),
            $this->connection,
            TestPlan::of(Tier::SmallTeam, Frequency::Annual),
            TestDebit::ARRIVES,
        );
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());

        return $sponsorship;
    }

    /** @return array{PaymentIntent, string} the payment on its way, and the customer in Stripe */
    private function signUp(string $iban): array
    {
        foreach (['event_store', 'personal_data', 'portal_sponsorship', 'account', 'cache_items'] as $table) {
            $this->connection->executeStatement('DELETE FROM ' . $table);
        }

        $container = self::getContainer();
        $account = TestAccount::create(
            $container->get('test.repository_manager'),
            $container->get(Transaction::class),
            $container->get(PersonalDataRepository::class),
            new BillingDetails(...self::BILLING),
        );
        $this->client->getCookieJar()->set($account->session);
        $clientSecret = $this->request('POST', '/sponsorships', self::form(), 201)['clientSecret'];
        self::assertIsString($clientSecret);
        $payment = $this->stripe->paymentIntents->confirm(
            explode('_secret_', $clientSecret)[0],
            TestDebit::confirmation($iban) + ['return_url' => 'https://phpstan.org/sponsor'],
        );
        self::assertSame(['processing', ['sepa_debit']], [$payment->status, $payment->payment_method_types]);
        $customerId = $payment->customer;
        self::assertIsString($customerId);
        $this->send('payment_intent.processing', $payment);

        return [$payment, $customerId];
    }

    /** @return array<string, mixed> */
    private static function form(): array
    {
        return [
            'billing' => self::BILLING,
            'plan' => ['tier' => 'small-team', 'frequency' => 'annual', 'price' => 360_00],
            'oneTimeAmount' => null,
            'expectedTotal' => 435_60,
            'method' => 'sepa-debit',
        ];
    }

    /** @return ?string the client secret */
    private function upgradeToBronze(): ?string
    {
        $price = $this->request('GET', '/sponsorship/change/bronze-company/annual/120000')['now'];
        self::assertIsArray($price);
        self::assertIsArray($price['price']);
        $clientSecret = $this->request('POST', '/sponsorship/change', [
            'plan' => ['tier' => 'bronze-company', 'frequency' => 'annual', 'price' => 1200_00],
            'expectedTotal' => $price['price']['total'],
        ])['clientSecret'];
        self::assertTrue($clientSecret === null || is_string($clientSecret));

        return $clientSecret;
    }

    /** @return array<mixed> what the form showed */
    private function savePaymentMethod(string $iban): array
    {
        $form = $this->request('POST', '/sponsorship/payment-method');
        self::assertIsString($form['clientSecret']);
        $this->stripe->setupIntents->confirm(
            explode('_secret_', $form['clientSecret'])[0],
            TestDebit::confirmation($iban) + ['return_url' => 'https://phpstan.org/sponsor/manage'],
        );
        self::assertNull($this->request('PUT', '/sponsorship/payment-method')['clientSecret']);

        return $form;
    }

    /** @return array{mixed, mixed, mixed, mixed} the status, whether a debit is on its way, the tier, and the tier it pays for */
    private function sponsorship(): array
    {
        $sponsorships = $this->request('GET', '/account')['sponsorships'];
        self::assertIsArray($sponsorships);
        self::assertIsArray($sponsorships[0]);
        self::assertIsArray($sponsorships[0]['plan']);
        $requested = $sponsorships[0]['requestedPlan'];

        return [$sponsorships[0]['status'], $sponsorships[0]['isDebitSent'], $sponsorships[0]['plan']['tier'], is_array($requested) ? $requested['tier'] : null];
    }

    /** @return list<string> their subjects, without the requests that sent none */
    private function sentEmails(): array
    {
        return array_values(array_map(static fn (object $email) => $email instanceof Email ? (string) $email->getSubject() : '', self::getMailerMessages()));
    }

    /** @return non-empty-list<Invoice> the newest first */
    private function invoices(string $customerId): array
    {
        $invoices = array_values($this->stripe->invoices->all(['customer' => $customerId])->data);
        self::assertNotSame([], $invoices);

        return $invoices;
    }

    private function payment(Invoice $invoice): PaymentIntent
    {
        $payment = $this->stripe->invoicePayments->all(['invoice' => $invoice->id, 'expand' => ['data.payment.payment_intent']])->first()?->payment['payment_intent'];
        self::assertInstanceOf(PaymentIntent::class, $payment);

        return $payment;
    }

    /** @return array{string, float} the status and the total of the only one */
    private function takeInvoice(Invoice $invoice): array
    {
        $issued = $this->fakturoid->takeInvoices($invoice->id);
        self::assertCount(1, $issued);

        return [$issued[0]['status'], (float) $issued[0]['total']];
    }

    private function send(string $type, object $object): void
    {
        $payload = json_encode(['object' => 'event', 'type' => $type, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $this->client->request('POST', '/stripe/webhook', server: [
            'HTTP_STRIPE_SIGNATURE' => WebhookSignature::generateSignatureHeader($payload, 'whsec_missing'),
        ], content: $payload);
        self::assertResponseStatusCodeSame(204, $type . ' ' . $this->client->getResponse()->headers->get('X-Debug-Exception'));
    }

    /**
     * @param array<string, mixed> $body
     * @return array<mixed>
     */
    private function request(string $method, string $path, array $body = [], int $status = 200): array
    {
        $this->client->jsonRequest($method, $path, $body);
        self::assertResponseStatusCodeSame($status, (string) $this->client->getResponse()->getContent());
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);

        return $answer;
    }
}

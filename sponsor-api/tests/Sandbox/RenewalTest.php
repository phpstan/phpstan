<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Stripe\StripeSignupClient;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use Stripe\Invoice;
use Stripe\StripeClient;
use Stripe\WebhookSignature;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Moves Stripe's test clock to the next month. Only VIES is replaced, and the webhooks are sent by the test. */
#[CoversNothing]
final class RenewalTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private ?string $clock = null;

    protected function tearDown(): void
    {
        if ($this->clock !== null) {
            self::stripe()->testHelpers->testClocks->delete($this->clock);
        }

        parent::tearDown();
    }

    public function testVatIsAnnouncedAndChargedOnceTheVatIdIsNoLongerRegistered(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient(static fn () => new JsonMockResponse(['valid' => false])));
        $connection = self::getContainer()->get(Connection::class);
        $connection->executeStatement('DELETE FROM event_store');
        $connection->executeStatement('DELETE FROM personal_data');
        $connection->executeStatement('DELETE FROM portal_sponsorship');
        $connection->executeStatement('DELETE FROM account');

        $sponsorshipId = SponsorshipId::generate();
        $plan = new Plan(Tier::SmallTeam, Frequency::Monthly);
        self::signUp($sponsorshipId, $plan);
        $clock = self::stripe()->testHelpers->testClocks->create(['frozen_time' => time()]);
        $this->clock = $clock->id;
        $customer = self::stripe()->customers->create(['name' => 'Test', 'test_clock' => $clock->id]);
        [$subscriptionId, $clientSecret] = self::getContainer()->get(StripeSignupClient::class)
            ->createSubscription($sponsorshipId, $customer->id, $plan, VatTreatment::ReverseCharge);
        self::getContainer()->get(Transaction::class)->run(static function () use ($sponsorshipId, $subscriptionId): void {
            $sponsorships = self::getContainer()->get('test.repository_manager')->get(Sponsorship::class);
            $sponsorship = $sponsorships->load($sponsorshipId);
            $sponsorship->linkStripeSubscription($subscriptionId);
            $sponsorships->save($sponsorship);
        });
        self::stripe()->paymentIntents->confirm(explode('_secret_', $clientSecret)[0], [
            'payment_method' => 'pm_card_visa',
            'return_url' => 'https://phpstan.org/sponsor',
        ]);
        $first = self::latestInvoice($subscriptionId);
        self::send($client, 'invoice.paid', $first);
        $periodEnd = self::stripe()->subscriptions->retrieve($subscriptionId)->items->first()->current_period_end ?? 0;

        // the payment of the first month was the first email
        self::mockTime(new DateTimeImmutable('@' . $periodEnd)->modify('-10 days'));
        self::checkVat();
        self::checkVat();
        self::assertEmailCount(2);
        self::assertSame('VAT will be added to your PHPStan sponsorship', self::subject(1));

        self::advance($clock->id, $periodEnd + 60);
        self::mockTime(new DateTimeImmutable('@' . $periodEnd)->modify('+1 minute'));
        $draft = self::latestInvoice($subscriptionId);
        self::assertSame(['draft', 30_00], [$draft->status, $draft->total]);
        self::send($client, 'invoice.created', $draft);
        self::assertSame(36_30, self::latestInvoice($subscriptionId)->total);

        self::advance($clock->id, $periodEnd + 2 * 3600);
        $renewal = self::latestInvoice($subscriptionId);
        self::assertSame([$draft->id, 'paid', 36_30], [$renewal->id, $renewal->status, $renewal->amount_paid]);
        self::send($client, 'invoice.paid', $renewal);

        $fakturoid = FakturoidTestAccount::connect();
        [$second] = $fakturoid->takeInvoices($renewal->id);
        [$original] = $fakturoid->takeInvoices($first->id);
        self::assertSame([30.0, ['phpstan-sponsorship', 'small-team', 'customer-eu', 'reverse-charge']], [(float) $original['total'], $original['tags']]);
        self::assertSame([36.3, ['phpstan-sponsorship', 'small-team', 'customer-eu']], [(float) $second['total'], $second['tags']]);

        self::assertSame(
            ['sponsorship.started', 'sponsorship.stripe_subscription_linked', 'sponsorship.activated', 'sponsorship.renewed'],
            $connection->fetchFirstColumn("SELECT event_name FROM event_store WHERE stream LIKE 'sponsorship-%' ORDER BY playhead"),
        );
        self::assertEmailCount(3);
        self::assertSame('Your PHPStan sponsorship was renewed', self::subject(2));
    }

    private static function signUp(SponsorshipId $sponsorshipId, Plan $plan): void
    {
        self::getContainer()->get(Transaction::class)->run(static function () use ($sponsorshipId, $plan): void {
            $repositories = self::getContainer()->get('test.repository_manager');
            $sponsorId = SponsorId::generate();
            $detailsId = PersonalDataId::generate();
            self::getContainer()->get(PersonalDataRepository::class)->addBillingDetails(
                $detailsId,
                $sponsorId,
                new BillingDetails('Test', 'test@example.com', 'Street 1', 'City', '10115', 'DE', 'DE100'),
            );
            $sponsor = Sponsor::register($sponsorId, $detailsId, 'DE');
            $sponsor->vatIdChecked($detailsId, true, new DateTimeImmutable(), null);
            $repositories->get(Sponsor::class)->save($sponsor);
            $repositories->get(Sponsorship::class)->save(Sponsorship::start($sponsorshipId, $sponsorId, $plan));
        });
    }

    private static function checkVat(): void
    {
        self::assertNotNull(self::$kernel);
        $command = new CommandTester(new Application(self::$kernel)->find('app:renewals:check-vat'));
        self::assertSame(Command::SUCCESS, $command->execute([]));
    }

    private static function subject(int $index): ?string
    {
        $email = self::getMailerMessage($index);
        self::assertInstanceOf(Email::class, $email);

        return $email->getSubject();
    }

    private static function advance(string $clock, int $time): void
    {
        self::stripe()->testHelpers->testClocks->advance($clock, ['frozen_time' => $time]);
        while (self::stripe()->testHelpers->testClocks->retrieve($clock)->status !== 'ready') {
            sleep(1);
        }
    }

    private static function latestInvoice(string $subscriptionId): Invoice
    {
        $invoice = self::stripe()->invoices->all(['subscription' => $subscriptionId, 'limit' => 1])->first();
        self::assertNotNull($invoice);

        return $invoice;
    }

    private static function send(KernelBrowser $client, string $type, Invoice $invoice): void
    {
        $payload = json_encode(['object' => 'event', 'type' => $type, 'data' => ['object' => $invoice]], JSON_THROW_ON_ERROR);
        $client->request('POST', '/stripe/webhook', server: [
            'HTTP_STRIPE_SIGNATURE' => WebhookSignature::generateSignatureHeader($payload, 'whsec_missing'),
        ], content: $payload);
        self::assertResponseStatusCodeSame(204, $type);
    }

    private static function stripe(): StripeClient
    {
        return self::getContainer()->get(StripeClient::class);
    }
}

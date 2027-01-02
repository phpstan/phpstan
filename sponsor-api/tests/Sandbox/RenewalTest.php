<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsorship\Frequency;
use App\Sponsorship\Tier;
use App\Stripe\StripeSignupClient;
use App\Tests\TestAccount;
use App\Tests\TestPlan;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use Stripe\StripeClient;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Moves Stripe's test clock to the next payment. Only VIES is replaced. */
#[CoversNothing]
final class RenewalTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private ?ClockedSponsorship $sponsorship = null;

    protected function tearDown(): void
    {
        $this->sponsorship?->delete();

        parent::tearDown();
    }

    public function testVatIsAnnouncedAndChargedOnceTheVatIdIsNoLongerRegistered(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient(static fn () => new JsonMockResponse(['valid' => false])));
        $container = self::getContainer();
        $connection = $container->get(Connection::class);
        foreach (['event_store', 'personal_data', 'portal_sponsorship', 'account', 'cache_items'] as $table) {
            $connection->executeStatement('DELETE FROM ' . $table);
        }

        $repositories = $container->get('test.repository_manager');
        $transaction = $container->get(Transaction::class);
        $account = TestAccount::create(
            $repositories,
            $transaction,
            $container->get(PersonalDataRepository::class),
            new BillingDetails('Test', 'test@example.com', 'Street 1', 'City', '10115', 'DE', 'DE100'),
        );
        $transaction->run(static function () use ($repositories, $account): void {
            $sponsor = $repositories->get(Sponsor::class)->load($account->id);
            $sponsor->vatIdChecked($sponsor->detailsId(), true, new DateTimeImmutable(), null);
            $repositories->get(Sponsor::class)->save($sponsor);
        });
        $this->sponsorship = $sponsorship = ClockedSponsorship::start(
            $client,
            $container->get(StripeClient::class),
            $container->get(StripeSignupClient::class),
            $repositories,
            $transaction,
            $account->id,
            TestPlan::of(Tier::SmallTeam, Frequency::Monthly),
            VatTreatment::ReverseCharge,
        );
        $periodEnd = self::periodEnd($sponsorship);

        self::mockTime($periodEnd->modify('-10 days'));
        self::checkRenewals();
        self::checkRenewals();
        self::assertSame(['Thank you for sponsoring PHPStan', 'VAT will be added to your PHPStan sponsorship'], self::sentEmails());

        $sponsorship->moveTo($periodEnd->modify('+1 minute'));
        [$draft] = $sponsorship->invoices();
        self::assertSame(['draft', 30_00], [$draft->status, $draft->total]);
        $sponsorship->send('invoice.created', $draft);
        self::assertSame(36_30, $sponsorship->invoices()[0]->total);

        $sponsorship->moveTo($periodEnd->modify('+2 hours'));
        [$renewal] = $sponsorship->invoices();
        self::assertSame([$draft->id, 'paid', 36_30], [$renewal->id, $renewal->status, $renewal->amount_paid]);
        $sponsorship->send('invoice.paid', $renewal);

        $fakturoid = FakturoidTestAccount::connect();
        [$second] = $fakturoid->takeInvoices($renewal->id);
        [$original] = $fakturoid->takeInvoices($sponsorship->firstInvoice->id);
        self::assertSame([30.0, ['phpstan-sponsorship', 'small-team', 'customer-eu', 'reverse-charge']], [(float) $original['total'], $original['tags']]);
        self::assertSame([36.3, ['phpstan-sponsorship', 'small-team', 'customer-eu']], [(float) $second['total'], $second['tags']]);

        self::assertSame(
            ['sponsorship.started', 'sponsorship.stripe_subscription_linked', 'sponsorship.activated', 'sponsorship.renewed'],
            $connection->fetchFirstColumn("SELECT event_name FROM event_store WHERE stream LIKE 'sponsorship-%' ORDER BY playhead"),
        );
        self::assertSame('Your PHPStan sponsorship was renewed', array_last(self::sentEmails()));
        self::assertCount(3, self::sentEmails());
    }

    public function testAnnualRenewalIsAnnounced(): void
    {
        $sponsorship = $this->startAlone(Frequency::Annual);
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());
        $periodEnd = self::periodEnd($sponsorship);

        self::mockTime($periodEnd->modify('-15 days'));
        self::checkRenewals();
        self::assertSame(['Thank you for sponsoring PHPStan'], self::sentEmails());

        self::mockTime($periodEnd->modify('-13 days'));
        self::checkRenewals();
        self::checkRenewals();
        self::assertSame(['Thank you for sponsoring PHPStan', 'Your PHPStan sponsorship renews soon'], self::sentEmails());
        FakturoidTestAccount::connect()->takeInvoices($sponsorship->firstInvoice->id);
    }

    /** Stripe does not send a webhook about it, so the check has to ask. */
    public function testCardThatTheBankReplacedIsNotReported(): void
    {
        $sponsorship = $this->startAlone(Frequency::Monthly);
        $periodEnd = self::periodEnd($sponsorship);
        $sponsorship->expireCard($periodEnd->modify('first day of last month'));
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());
        $sponsorship->expireCard($periodEnd->modify('+2 years'));

        self::mockTime($periodEnd->modify('-10 days'));
        self::checkRenewals();
        self::assertSame(['Thank you for sponsoring PHPStan'], self::sentEmails());

        $sponsorship->expireCard($periodEnd->modify('first day of last month'));
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());
        self::checkRenewals();
        self::checkRenewals();
        self::assertSame(['Thank you for sponsoring PHPStan', 'Your card expires before your next payment'], self::sentEmails());
        FakturoidTestAccount::connect()->takeInvoices($sponsorship->firstInvoice->id);
    }

    public function testSponsorIsAskedToConfirmThePayment(): void
    {
        $sponsorship = $this->startAlone(Frequency::Monthly);
        $sponsorship->payWith('pm_card_authenticationRequired');
        $sponsorship->moveTo(self::periodEnd($sponsorship)->modify('+2 hours'));
        [$renewal] = $sponsorship->invoices();
        $sponsorship->send('invoice.payment_action_required', $renewal);
        $sponsorship->send('invoice.payment_failed', $renewal);

        self::assertSame('overdue', self::getContainer()->get(Connection::class)->fetchOne('SELECT status FROM portal_sponsorship'));
        self::assertSame(['Thank you for sponsoring PHPStan', 'Your bank wants you to confirm your payment to PHPStan'], self::sentEmails());
        FakturoidTestAccount::connect()->takeInvoices($sponsorship->firstInvoice->id);
    }

    private function startAlone(Frequency $frequency): ClockedSponsorship
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();

        return $this->sponsorship = ClockedSponsorship::startAlone(
            $client,
            $container->get(StripeClient::class),
            $container->get(StripeSignupClient::class),
            $container->get('test.repository_manager'),
            $container->get(Transaction::class),
            $container->get(PersonalDataRepository::class),
            $container->get(Connection::class),
            TestPlan::of(Tier::SmallTeam, $frequency),
        );
    }

    private static function periodEnd(ClockedSponsorship $sponsorship): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . ($sponsorship->subscription()->items->first()->current_period_end ?? 0));
    }

    private static function checkRenewals(): void
    {
        self::assertNotNull(self::$kernel);
        $command = new CommandTester(new Application(self::$kernel)->find('app:renewals:check'));
        self::assertSame(Command::SUCCESS, $command->execute([]));
    }

    /** @return list<string> */
    private static function sentEmails(): array
    {
        return SentEmails::toSponsor(self::getMailerMessages());
    }
}

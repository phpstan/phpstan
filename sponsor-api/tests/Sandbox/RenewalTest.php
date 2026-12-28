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
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Moves Stripe's test clock to the next month. Only VIES is replaced. */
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
        $periodEnd = new DateTimeImmutable('@' . ($sponsorship->subscription()->items->first()->current_period_end ?? 0));

        // the payment of the first month was the first email
        self::mockTime($periodEnd->modify('-10 days'));
        self::checkVat();
        self::checkVat();
        self::assertEmailCount(2);
        self::assertSame('VAT will be added to your PHPStan sponsorship', self::subject(1));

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
        self::assertEmailCount(3);
        self::assertSame('Your PHPStan sponsorship was renewed', self::subject(2));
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
}

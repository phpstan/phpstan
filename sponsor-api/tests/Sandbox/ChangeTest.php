<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataRepository;
use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\Tier;
use App\Stripe\StripeSignupClient;
use App\Tests\TestAccount;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use Stripe\Invoice;
use Stripe\StripeClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Changes the tier and the frequency in the portal, and checks what Stripe charged. */
#[CoversNothing]
final class ChangeTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    private ?ClockedSponsorship $sponsorship = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    protected function tearDown(): void
    {
        $this->sponsorship?->delete();

        parent::tearDown();
    }

    public function testUpgradesArePaidNowWithoutTheUnusedTime(): void
    {
        $sponsorship = $this->start(new Plan(Tier::SmallTeam, Frequency::Monthly));
        $start = $sponsorship->subscription()->items->first()->current_period_start ?? 0;
        $monthEnd = $sponsorship->subscription()->items->first()->current_period_end ?? 0;

        // a higher tier on the tenth day
        $today = new DateTimeImmutable('@' . $start)->modify('+10 days');
        $sponsorship->moveTo($today);
        $midnight = $today->setTime(0, 0)->getTimestamp();
        $unused = ($monthEnd - $midnight) / ($monthEnd - $start);
        $credit = (int) round(30_00 * $unused);
        $bronze = (int) round(100_00 * $unused);
        $net = $bronze - $credit;
        $total = $net + (int) round($net * 0.21);
        self::assertSame(
            [
                'now' => ['price' => ['net' => $net, 'vat' => $total - $net, 'total' => $total], 'unused' => $credit, 'paidUntil' => gmdate(DATE_ATOM, $monthEnd)],
                'renewal' => ['net' => 100_00, 'vat' => 21_00, 'total' => 121_00],
            ],
            $this->request('GET', '/sponsorship/change/bronze-company/monthly'),
        );
        $this->client->jsonRequest('POST', '/sponsorship/change', self::change('bronze-company', 'monthly', $total - 1));
        self::assertResponseStatusCodeSame(409);

        $sponsorship->payWith('pm_card_chargeCustomerFail');
        $declined = $this->request('POST', '/sponsorship/change', self::change('bronze-company', 'monthly', $total));
        self::assertIsString($declined['clientSecret']);
        self::assertSame(['small-team', 'monthly', 'active'], $this->plan());

        $sponsorship->payWith('pm_card_visa');
        self::assertSame(['clientSecret' => null], $this->request('POST', '/sponsorship/change', self::change('bronze-company', 'monthly', $total)));
        self::assertSame(['bronze-company', 'monthly', 'active'], $this->plan());
        [$tier, $voided] = $sponsorship->invoices();
        self::assertSame(['paid', $total], [$tier->status, $tier->amount_paid]);
        self::assertSame(['void', 0], [$voided->status, $voided->amount_paid]);

        // annually and a higher tier ten days later: the paid month becomes the first one of the year
        $today = $today->modify('+10 days');
        $sponsorship->moveTo($today);
        $previousMidnight = $midnight;
        $midnight = $today->setTime(0, 0)->getTimestamp();
        $yearEnd = new DateTimeImmutable('@' . $start)->modify('+1 year')->getTimestamp();
        // Stripe credits a part of what the first change cost, which was rounded already
        $credit = (int) round($bronze * ($monthEnd - $midnight) / ($monthEnd - $previousMidnight));
        $net = (int) round(3_600_00 * ($yearEnd - $midnight) / ($yearEnd - $start)) - $credit;
        $total = $net + (int) round($net * 0.21);
        self::assertSame(['clientSecret' => null], $this->request('POST', '/sponsorship/change', self::change('silver-company', 'annual', $total)));
        self::assertSame(['silver-company', 'annual', 'active'], $this->plan());
        [$year] = $sponsorship->invoices();
        self::assertSame(['paid', $total], [$year->status, $year->amount_paid]);

        // the webhooks arrive after all that
        $sponsorship->send('invoice.voided', $voided);
        $sponsorship->send('invoice.paid', $tier);
        $sponsorship->send('invoice.paid', $year);

        $sponsorship->moveTo(new DateTimeImmutable('@' . $yearEnd)->modify('+2 hours'));
        [$renewal] = $sponsorship->invoices();
        self::assertSame(['subscription_cycle', 'paid', 4_356_00], [$renewal->billing_reason, $renewal->status, $renewal->amount_paid]);
        $sponsorship->send('invoice.paid', $renewal);

        self::assertSame([
            'sponsorship.started', 'sponsorship.stripe_subscription_linked', 'sponsorship.activated',
            'sponsorship.change_requested', 'sponsorship.change_failed',
            'sponsorship.change_requested', 'sponsorship.changed',
            'sponsorship.change_requested', 'sponsorship.changed',
            'sponsorship.renewed',
        ], self::events());
        self::assertInvoiced($sponsorship->firstInvoice, $tier, $year, $renewal);
    }

    public function testDowngradeStartsAtTheRenewal(): void
    {
        $sponsorship = $this->start(new Plan(Tier::BronzeCompany, Frequency::Annual));
        $yearEnd = new DateTimeImmutable('@' . ($sponsorship->subscription()->items->first()->current_period_end ?? 0));
        $sponsorship->moveTo($yearEnd->modify('-355 days'));

        self::assertSame(
            ['now' => null, 'renewal' => ['net' => 30_00, 'vat' => 6_30, 'total' => 36_30]],
            $this->request('GET', '/sponsorship/change/small-team/monthly'),
        );
        $change = self::change('small-team', 'monthly', null);
        self::assertSame(['clientSecret' => null], $this->request('POST', '/sponsorship/change', $change));
        $this->client->request('DELETE', '/sponsorship/change');
        self::assertResponseStatusCodeSame(204);
        self::assertNull($sponsorship->subscription()->schedule);

        self::assertSame(['clientSecret' => null], $this->request('POST', '/sponsorship/change', $change));
        self::assertSame(['bronze-company', 'annual', 'active'], $this->plan());

        $sponsorship->moveTo($yearEnd->modify('+1 minute'));
        [$draft] = $sponsorship->invoices();
        self::assertCount(2, $sponsorship->invoices(), 'nothing was charged during the year');
        self::assertSame(['draft', 36_30], [$draft->status, $draft->total]);
        $sponsorship->send('invoice.created', $draft);
        self::assertNull($sponsorship->subscription()->schedule);

        $sponsorship->moveTo($yearEnd->modify('+2 hours'));
        [$renewal] = $sponsorship->invoices();
        self::assertSame([$draft->id, 'paid', 36_30], [$renewal->id, $renewal->status, $renewal->amount_paid]);
        $sponsorship->send('invoice.paid', $renewal);

        $sponsorship->moveTo($yearEnd->modify('+1 month +2 hours'));
        [$next] = $sponsorship->invoices();
        self::assertNotSame($renewal->id, $next->id);
        self::assertSame(36_30, $next->total);

        self::assertSame([
            'sponsorship.started', 'sponsorship.stripe_subscription_linked', 'sponsorship.activated',
            'sponsorship.change_scheduled', 'sponsorship.scheduled_change_dropped', 'sponsorship.change_scheduled',
            'sponsorship.changed', 'sponsorship.renewed',
        ], self::events());
        self::assertInvoiced($sponsorship->firstInvoice, $renewal);
    }

    private function start(Plan $plan): ClockedSponsorship
    {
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
            new BillingDetails('Test', 'test@example.com', 'Street 1', 'City', '11000', 'CZ', null),
        );
        $this->client->getCookieJar()->set($account->session);

        return $this->sponsorship = ClockedSponsorship::start(
            $this->client,
            $container->get(StripeClient::class),
            $container->get(StripeSignupClient::class),
            $repositories,
            $transaction,
            $account->id,
            $plan,
            VatTreatment::Czech,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<mixed>
     */
    private function request(string $method, string $path, array $data = []): array
    {
        $this->client->jsonRequest($method, $path, $data);
        self::assertResponseIsSuccessful();
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }

    /** @return array{mixed, mixed, mixed} what the portal shows */
    private function plan(): array
    {
        $sponsorships = $this->request('GET', '/account')['sponsorships'];
        self::assertIsArray($sponsorships);
        self::assertCount(1, $sponsorships);
        self::assertIsArray($sponsorships[0]);
        self::assertIsArray($sponsorships[0]['plan']);

        return [$sponsorships[0]['plan']['tier'], $sponsorships[0]['plan']['frequency'], $sponsorships[0]['status']];
    }

    /** @return array{plan: array{tier: string, frequency: string}, expectedTotal: ?int} */
    private static function change(string $tier, string $frequency, ?int $expectedTotal): array
    {
        return ['plan' => ['tier' => $tier, 'frequency' => $frequency], 'expectedTotal' => $expectedTotal];
    }

    /** @return list<mixed> */
    private static function events(): array
    {
        return self::getContainer()->get(Connection::class)
            ->fetchFirstColumn("SELECT event_name FROM event_store WHERE stream LIKE 'sponsorship-%' ORDER BY playhead");
    }

    /** Each payment has one invoice in Fakturoid, for the same amount. */
    private static function assertInvoiced(Invoice ...$payments): void
    {
        $fakturoid = FakturoidTestAccount::connect();
        // the subject can be deleted after its last invoice
        foreach ($payments as $payment) {
            $issued = $fakturoid->takeInvoices($payment->id);
            self::assertSame([['paid', (float) $payment->amount_paid / 100]], array_map(static fn (array $invoice) => [$invoice['status'], (float) $invoice['total']], $issued));
        }
    }
}

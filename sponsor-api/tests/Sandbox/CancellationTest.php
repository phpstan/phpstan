<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\PersonalDataRepository;
use App\Sponsorship\Frequency;
use App\Sponsorship\Tier;
use App\Stripe\StripeSignupClient;
use App\Tests\TestPlan;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use Stripe\StripeClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Cancels and resumes in the portal and in Stripe, and checks that nothing is charged afterwards. */
#[CoversNothing]
final class CancellationTest extends WebTestCase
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

    public function testRunsUntilTheEndOfThePaidPeriod(): void
    {
        $sponsorship = $this->start();
        $monthEnd = $sponsorship->subscription()->items->first()->current_period_end ?? 0;

        // Stripe refuses to cancel a subscription with a scheduled change, unless it is dropped
        $this->client->jsonRequest('POST', '/sponsorship/change', ['plan' => ['tier' => 'individual-developer', 'frequency' => 'monthly', 'price' => 5_00], 'expectedTotal' => null]);
        self::assertResponseIsSuccessful();
        $this->request('POST');
        self::assertSame([$monthEnd, null], [$sponsorship->subscription()->cancel_at, $sponsorship->subscription()->schedule]);
        $this->request('POST');
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());

        $this->request('DELETE');
        self::assertNull($sponsorship->subscription()->cancel_at);
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());
        $this->client->request('DELETE', '/sponsorship/cancellation');
        self::assertResponseStatusCodeSame(422);

        // the same in the Dashboard
        $sponsorship->send('customer.subscription.updated', $sponsorship->cancelAtPeriodEnd(true));
        $sponsorship->send('customer.subscription.updated', $sponsorship->cancelAtPeriodEnd(false));

        // the webhook comes before the answer to our call
        $sponsorship->cancelAtPeriodEnd(true, ['cancelled_by' => 'sponsor']);
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());
        $this->request('POST');

        $sponsorship->moveTo(new DateTimeImmutable('@' . $monthEnd)->modify('+2 hours'));
        self::assertSame('canceled', $sponsorship->subscription()->status);
        self::assertCount(1, $sponsorship->invoices());
        // this one was delayed
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());
        $sponsorship->send('customer.subscription.deleted', $sponsorship->subscription());

        self::assertSame([
            'started', 'stripe_subscription_linked', 'activated', 'change_scheduled',
            'scheduled_change_dropped', 'cancelled by sponsor', 'resumed',
            'cancelled by phpstan', 'resumed',
            'cancelled by sponsor', 'ended: cancelled',
        ], self::events());
        self::assertSame([
            'Thank you for sponsoring PHPStan',
            'Your PHPStan sponsorship will change',
            'Your PHPStan sponsorship is cancelled',
            'Your PHPStan sponsorship is cancelled',
            'Your PHPStan sponsorship is cancelled',
            'Your PHPStan sponsorship has ended',
        ], self::subjects());
        self::assertSame([
            'New sponsorship: Test, Small Team',
            'Sponsorship cancelled: Test, Small Team',
            'Sponsorship cancelled: Test, Small Team',
            'Sponsorship cancelled: Test, Small Team',
            'Sponsorship ended: Test, Small Team',
        ], SentEmails::toUs(self::getMailerMessages()));
        FakturoidTestAccount::connect()->takeInvoices($sponsorship->firstInvoice->id);
    }

    #[TestWith(['+1 minute', 'draft'])]
    #[TestWith(['+2 hours', 'open'])]
    public function testEndsAtOnceWhenTheRenewalIsNotPaid(string $time, string $status): void
    {
        $sponsorship = $this->start();
        $monthEnd = new DateTimeImmutable('@' . ($sponsorship->subscription()->items->first()->current_period_end ?? 0));
        $sponsorship->payWith('pm_card_chargeCustomerFail');
        $sponsorship->moveTo($monthEnd->modify($time));
        [$renewal] = $sponsorship->invoices();
        self::assertSame($status, $renewal->status);
        if ($status === 'open') {
            $sponsorship->send('invoice.payment_failed', $renewal);
        }

        $this->request('POST');
        self::assertSame('canceled', $sponsorship->subscription()->status);
        $this->client->request('DELETE', '/sponsorship/cancellation');
        self::assertResponseStatusCodeSame(422);
        $sponsorship->send('customer.subscription.deleted', $sponsorship->subscription());

        // Stripe would have tried the card again by then
        $sponsorship->moveTo($monthEnd->modify('+10 days'));
        [$voided] = $sponsorship->invoices();
        self::assertSame([$renewal->id, 'void', 0], [$voided->id, $voided->status, $voided->amount_paid]);
        self::assertCount(2, $sponsorship->invoices());

        self::assertSame(
            ['started', 'stripe_subscription_linked', 'activated', ...($status === 'open' ? ['fell_overdue'] : []), 'ended: cancelled'],
            self::events(),
        );
        self::assertSame(
            ['Thank you for sponsoring PHPStan', ...($status === 'open' ? ['Your payment to PHPStan failed'] : []), 'Your PHPStan sponsorship has ended'],
            self::subjects(),
        );
        FakturoidTestAccount::connect()->takeInvoices($sponsorship->firstInvoice->id);
    }

    public function testKeepsWhatWasPaidBeforeWeHeardAboutIt(): void
    {
        $sponsorship = $this->start();
        $monthEnd = new DateTimeImmutable('@' . ($sponsorship->subscription()->items->first()->current_period_end ?? 0));
        $sponsorship->moveTo($monthEnd->modify('+2 hours'));
        [$renewal] = $sponsorship->invoices();
        self::assertSame('paid', $renewal->status);

        $this->request('POST');

        self::assertSame(['active', $sponsorship->subscription()->items->first()?->current_period_end], [$sponsorship->subscription()->status, $sponsorship->subscription()->cancel_at]);
        self::assertSame(['started', 'stripe_subscription_linked', 'activated', 'renewed', 'cancelled by sponsor'], self::events());
        $fakturoid = FakturoidTestAccount::connect();
        self::assertCount(1, $fakturoid->takeInvoices($renewal->id));
        $fakturoid->takeInvoices($sponsorship->firstInvoice->id);
    }

    private function start(): ClockedSponsorship
    {
        $container = self::getContainer();

        return $this->sponsorship = ClockedSponsorship::startAlone(
            $this->client,
            $container->get(StripeClient::class),
            $container->get(StripeSignupClient::class),
            $container->get('test.repository_manager'),
            $container->get(Transaction::class),
            $container->get(PersonalDataRepository::class),
            $container->get(Connection::class),
            TestPlan::of(Tier::SmallTeam, Frequency::Monthly),
        );
    }

    private function request(string $method): void
    {
        $this->client->request($method, '/sponsorship/cancellation');
        self::assertResponseStatusCodeSame(204);
    }

    /** @return list<mixed> */
    private static function events(): array
    {
        return self::getContainer()->get(Connection::class)->fetchFirstColumn(<<<'SQL'
            SELECT CONCAT(REPLACE(event_name, 'sponsorship.', ''), ' by ' || (event_payload::json->>'by'), ': ' || (event_payload::json->>'reason'))
            FROM event_store WHERE stream LIKE 'sponsorship-%' ORDER BY playhead
            SQL);
    }

    /** @return list<string> */
    private static function subjects(): array
    {
        return SentEmails::toSponsor(self::getMailerMessages());
    }
}

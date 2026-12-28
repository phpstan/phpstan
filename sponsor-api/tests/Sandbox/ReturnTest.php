<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\PersonalDataRepository;
use App\Sponsorship\Frequency;
use App\Sponsorship\Tier;
use App\Stripe\StripeSignupClient;
use App\Tests\TestPlan;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use Stripe\Dispute;
use Stripe\StripeClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Money that goes back to the sponsor, by our refund or by their bank. */
#[CoversNothing]
final class ReturnTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    private StripeClient $stripe;

    private FakturoidTestAccount $fakturoid;

    private ?ClockedSponsorship $sponsorship = null;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTPS' => 'on']);
        $this->client->disableReboot();
        $this->stripe = self::getContainer()->get(StripeClient::class);
        $this->fakturoid = FakturoidTestAccount::connect();
    }

    protected function tearDown(): void
    {
        $this->sponsorship?->delete();

        parent::tearDown();
    }

    public function testRefundsGetCreditNotesAndTheSponsorshipGoesOn(): void
    {
        $sponsorship = $this->start(null);
        $paymentId = $sponsorship->payment()->id;
        $first = $this->stripe->refunds->create(['payment_intent' => $paymentId, 'amount' => 10_00]);
        $sponsorship->send('refund.created', $first);
        $sponsorship->send('refund.updated', $first);
        $second = $this->stripe->refunds->create(['payment_intent' => $paymentId]);
        $sponsorship->send('refund.created', $second);

        [$status, $invoices] = $this->account();
        self::assertSame('active', $status);
        self::assertEqualsCanonicalizing([[-26_30, true, true], [-10_00, true, true], [36_30, true, false]], $invoices);
        self::assertSame(['Thank you for sponsoring PHPStan', 'Your refund from PHPStan', 'Your refund from PHPStan'], $this->sentEmails());
        foreach ([$first->id, $second->id] as $id) {
            $this->client->request('GET', sprintf('/invoices/%s/pdf', $id));
            self::assertResponseHeaderSame('Content-Type', 'application/pdf');
            self::assertStringContainsString('PHPStan-credit-note-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        }

        // Fakturoid corrects an invoice only once
        self::assertSame([['invoice', 'paid', -26.3]], $this->take($second->id));
        self::assertSame([['correction', 'paid', -10.0]], $this->take($first->id));
        self::assertSame([['invoice', 'paid', 36.3]], $this->take($sponsorship->firstInvoice->id));
    }

    public function testDebitTakenBackByTheBankEndsTheSponsorship(): void
    {
        $sponsorship = $this->start(TestDebit::IS_DISPUTED);
        $dispute = $this->waitForDispute($sponsorship->payment()->id);
        $sponsorship->send('charge.dispute.created', $dispute);
        // the end that we asked for must not look like a cancellation
        $sponsorship->send('customer.subscription.deleted', $sponsorship->subscription());
        $sponsorship->send('charge.dispute.closed', $dispute);

        self::assertSame('canceled', $sponsorship->subscription()->status);
        [$status, $invoices] = $this->account();
        self::assertSame('ended', $status);
        self::assertEqualsCanonicalizing([[-435_60, true, true], [435_60, true, false]], $invoices);
        self::assertEqualsCanonicalizing(
            ['Thank you for sponsoring PHPStan', 'Your payment to PHPStan was returned', 'Your PHPStan sponsorship has ended'],
            $this->sentEmails(),
        );
        self::assertSame([['correction', 'paid', -435.6]], $this->take($dispute->id));
        self::assertSame([['invoice', 'paid', 435.6]], $this->take($sponsorship->firstInvoice->id));
    }

    public function testWeAreToldToAnswerADispute(): void
    {
        $sponsorship = $this->start(null, 'pm_card_createDispute');
        $dispute = $this->waitForDispute($sponsorship->payment()->id, Dispute::STATUS_NEEDS_RESPONSE);
        $sponsorship->send('charge.dispute.created', $dispute);
        $sponsorship->send('charge.dispute.created', $dispute);

        self::assertSame('active', $this->account()[0]);
        self::assertSame(['Thank you for sponsoring PHPStan'], $this->sentEmails());
        self::assertSame(['New sponsorship: Test, Small Team', 'Disputed payment: Test, €36.30'], SentEmails::toUs(self::getMailerMessages()));
        self::assertSame([['invoice', 'paid', 36.3]], $this->take($sponsorship->firstInvoice->id));
    }

    private function start(?string $iban, string $testCard = 'pm_card_visa'): ClockedSponsorship
    {
        $container = self::getContainer();

        return $this->sponsorship = ClockedSponsorship::startAlone(
            $this->client,
            $this->stripe,
            $container->get(StripeSignupClient::class),
            $container->get('test.repository_manager'),
            $container->get(Transaction::class),
            $container->get(PersonalDataRepository::class),
            $container->get(Connection::class),
            TestPlan::of(Tier::SmallTeam, $iban === null ? Frequency::Monthly : Frequency::Annual),
            $iban,
            $testCard,
        );
    }

    private function waitForDispute(string $paymentIntentId, string $status = Dispute::STATUS_LOST): Dispute
    {
        for ($attempt = 0; $attempt < 90; $attempt++) {
            $dispute = $this->stripe->disputes->all(['payment_intent' => $paymentIntentId])->first();
            if ($dispute?->status === $status) {
                return $dispute;
            }

            sleep(2);
        }

        self::fail('The bank has not taken the debit back.');
    }

    /** @return array{mixed, list<array{mixed, mixed, mixed}>} the status of the sponsorship, and the total of each invoice, whether it has a PDF and whether it is a credit note */
    private function account(): array
    {
        $this->client->request('GET', '/account');
        self::assertResponseIsSuccessful();
        /** @var array{sponsorships: list<array{status: string}>, invoices: list<array{total: int, hasPdf: bool, isCreditNote: bool}>} $account */
        $account = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return [
            $account['sponsorships'][0]['status'],
            array_map(static fn (array $invoice) => [$invoice['total'], $invoice['hasPdf'], $invoice['isCreditNote']], $account['invoices']),
        ];
    }

    /** @return list<string> their subjects, without the requests that sent none */
    private function sentEmails(): array
    {
        return SentEmails::toSponsor(self::getMailerMessages());
    }

    /** @return list<array{string, string, float}> */
    private function take(string $id): array
    {
        return array_map(static fn (array $invoice) => [$invoice['document_type'], $invoice['status'], (float) $invoice['total']], $this->fakturoid->takeInvoices($id));
    }
}

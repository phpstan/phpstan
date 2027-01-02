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
use Stripe\StripeClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Replaces the card before a renewal and after a declined one. Stripe's test cards stand in for its fields in the browser. */
#[CoversNothing]
final class PaymentMethodTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private ?ClockedSponsorship $sponsorship = null;

    private KernelBrowser $client;

    protected function tearDown(): void
    {
        $this->sponsorship?->delete();

        parent::tearDown();
    }

    public function testNewCardPaysForTheOverdueRenewalAndTheNextOnes(): void
    {
        $this->client = self::createClient(server: ['HTTPS' => 'on']);
        $this->client->disableReboot();
        $container = self::getContainer();
        $this->sponsorship = $sponsorship = ClockedSponsorship::startAlone(
            $this->client,
            $container->get(StripeClient::class),
            $container->get(StripeSignupClient::class),
            $container->get('test.repository_manager'),
            $container->get(Transaction::class),
            $container->get(PersonalDataRepository::class),
            $container->get(Connection::class),
            TestPlan::of(Tier::SmallTeam, Frequency::Monthly),
        );
        $sponsorship->send('customer.subscription.updated', $sponsorship->subscription());
        self::assertSame(['active', 'Visa ending 4242'], $this->account());
        $this->client->request('PUT', '/sponsorship/payment-method');
        self::assertResponseStatusCodeSame(422, 'nothing was saved yet');

        // nothing is due, and this card will be declined later
        $this->saveCard('pm_card_chargeCustomerFail', null);
        self::assertNull($this->request('PUT', 200)['clientSecret']);
        self::assertSame(['active', 'Visa ending 0341'], $this->account());

        $periodEnd = new DateTimeImmutable('@' . ($sponsorship->subscription()->items->first()->current_period_end ?? 0));
        $sponsorship->moveTo($periodEnd->modify('+2 hours'));
        [$renewal] = $sponsorship->invoices();
        $sponsorship->send('invoice.payment_failed', $renewal);
        self::assertSame(['overdue', 'Visa ending 0341'], $this->account());

        $this->saveCard('pm_card_chargeCustomerFail', 36_30);
        self::assertIsString($this->request('PUT', 200)['clientSecret']);
        self::assertSame(['overdue', 'Visa ending 0341'], $this->account());

        $this->saveCard('pm_card_mastercard', 36_30);
        self::assertNull($this->request('PUT', 200)['clientSecret']);
        self::assertSame(['active', 'Mastercard ending 4444'], $this->account());
        self::assertSame('paid', $sponsorship->invoices()[0]->status);

        $sponsorship->moveTo($periodEnd->modify('+1 month +4 hours'));
        self::assertSame(['paid', 36_30], [$sponsorship->invoices()[0]->status, $sponsorship->invoices()[0]->amount_paid]);
        self::assertNotSame($renewal->id, $sponsorship->invoices()[0]->id);

        self::assertSame([
            'Thank you for sponsoring PHPStan',
            'Your PHPStan sponsorship has a new payment method',
            'Your payment to PHPStan failed',
            'Your PHPStan sponsorship was renewed',
        ], SentEmails::toSponsor(self::getMailerMessages()));
        $fakturoid = FakturoidTestAccount::connect();
        self::assertCount(1, $fakturoid->takeInvoices($renewal->id));
        $fakturoid->takeInvoices($sponsorship->firstInvoice->id);
    }

    private function saveCard(string $testCard, ?int $due): void
    {
        $form = $this->request('POST', 200);
        self::assertSame($due, $form['due']);
        self::assertIsString($form['clientSecret']);
        self::getContainer()->get(StripeClient::class)->setupIntents->confirm(explode('_secret_', $form['clientSecret'])[0], [
            'payment_method' => $testCard,
            'return_url' => 'https://phpstan.org/sponsor/manage',
        ]);
    }

    /** @return array<mixed> */
    private function request(string $method, int $status, string $path = '/sponsorship/payment-method'): array
    {
        $this->client->request($method, $path);
        self::assertResponseStatusCodeSame($status);
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }

    /** @return array{mixed, string} the status of the sponsorship, and its card without the changing expiry */
    private function account(): array
    {
        $account = $this->request('GET', 200, '/account');
        self::assertIsArray($account['sponsorships']);
        self::assertIsArray($account['sponsorships'][0]);
        self::assertIsArray($account['paymentMethod']);
        self::assertIsString($account['paymentMethod']['label']);

        return [$account['sponsorships'][0]['status'], explode(',', $account['paymentMethod']['label'])[0]];
    }
}

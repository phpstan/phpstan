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

/** Changes the billing details around a renewal. */
#[CoversNothing]
final class BillingTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const array BILLING = ['name' => 'Test', 'email' => 'test@example.com', 'street' => 'Street 1', 'city' => 'City', 'postalCode' => '11000', 'country' => 'CZ', 'vatId' => null];

    private ?ClockedSponsorship $sponsorship = null;

    protected function tearDown(): void
    {
        $this->sponsorship?->delete();

        parent::tearDown();
    }

    public function testNewCountryDecidesTheVatOfTheRenewal(): void
    {
        $client = self::createClient(server: ['HTTPS' => 'on']);
        $client->disableReboot();
        $container = self::getContainer();
        $this->sponsorship = $sponsorship = ClockedSponsorship::startAlone(
            $client,
            $container->get(StripeClient::class),
            $container->get(StripeSignupClient::class),
            $container->get('test.repository_manager'),
            $container->get(Transaction::class),
            $container->get(PersonalDataRepository::class),
            $container->get(Connection::class),
            TestPlan::of(Tier::SmallTeam, Frequency::Monthly),
        );

        self::assertSame(30_00, self::save($client, 200, ['country' => 'US']));

        $periodEnd = new DateTimeImmutable('@' . ($sponsorship->subscription()->items->first()->current_period_end ?? 0));
        $sponsorship->moveTo($periodEnd->modify('+1 minute'));
        $sponsorship->send('invoice.created', $sponsorship->invoices()[0]);
        // the VAT of the renewal is settled now, but not the address
        self::save($client, 422, ['country' => 'SK']);
        self::assertSame(30_00, self::save($client, 200, ['country' => 'US', 'street' => 'Street 2']));

        $sponsorship->moveTo($periodEnd->modify('+2 hours'));
        [$renewal] = $sponsorship->invoices();
        self::assertSame(['paid', 30_00], [$renewal->status, $renewal->amount_paid]);
        $sponsorship->send('invoice.paid', $renewal);
        self::assertSame(36_30, self::save($client, 200, ['country' => 'SK']));

        $client->request('GET', '/account');
        $account = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($account);
        self::assertIsArray($account['invoices']);
        self::assertSame([30_00, 36_30], array_column($account['invoices'], 'total'));

        $fakturoid = FakturoidTestAccount::connect();
        self::assertSame(['phpstan-sponsorship', 'small-team', 'customer-non-eu'], $fakturoid->takeInvoices($renewal->id)[0]['tags']);
        $fakturoid->takeInvoices($sponsorship->firstInvoice->id);
    }

    /**
     * @param array<string, string> $change
     * @return mixed the total of the next payment
     */
    private static function save(KernelBrowser $client, int $status, array $change): mixed
    {
        $client->jsonRequest('PUT', '/account/billing', $change + self::BILLING);
        self::assertResponseStatusCodeSame($status);
        $body = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return is_array($body) && is_array($body['renewal'] ?? null) ? $body['renewal']['total'] : null;
    }
}

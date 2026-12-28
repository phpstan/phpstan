<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataRepository;
use App\Sponsorship\Frequency;
use App\Sponsorship\Period;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Tests\TestAccount;
use App\Tests\TestPlan;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Everything the form may ask for, up to the first call to Stripe. */
#[CoversNothing]
final class SignupTest extends WebTestCase
{
    private const array BILLING = [
        'name' => 'Beispiel GmbH',
        'email' => 'billing@beispiel.example',
        'street' => 'Hauptstraße 1',
        'city' => 'Berlin',
        'postalCode' => '10115',
        'country' => 'DE',
        'vatId' => 'DE100',
    ];

    public function testFormPreselectsCountry(): void
    {
        self::assertSame('CZ', self::get('/signup-form', new MockResponse('1;CZ;CZE;Czechia'))['country']);
    }

    public function testFormWorksWithoutCountry(): void
    {
        self::assertNull(self::get('/signup-form', new MockResponse('', ['error' => 'timeout']))['country']);
    }

    /** @param array<string, mixed> $reply */
    #[DataProvider('viesReplies')]
    public function testVatId(array $reply, string $answer): void
    {
        self::assertSame(['answer' => $answer], self::get('/vat-ids/DE/DE%20100', new JsonMockResponse($reply)));
    }

    /** @return iterable<array{array<string, mixed>, string}> */
    public static function viesReplies(): iterable
    {
        yield [['valid' => true], 'registered'];
        yield [['valid' => false], 'not-registered'];
        yield [['errorWrappers' => [['error' => 'MS_UNAVAILABLE']]], 'unavailable'];
    }

    public function testCzechVatIdIsNotChecked(): void
    {
        self::client()->request('GET', '/vat-ids/CZ/CZ12345678');

        self::assertResponseStatusCodeSame(404);
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('invalidSignups')]
    public function testInvalidSignupIsRefused(array $change): void
    {
        $client = self::client();
        self::signIn($client);
        self::submit($client, $change);

        self::assertResponseStatusCodeSame(422, json_encode($change, JSON_THROW_ON_ERROR));
        self::assertNothingSaved();
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidSignups(): iterable
    {
        yield 'neither plan nor amount' => [['plan' => null]];
        yield 'unknown tier' => [['plan' => ['tier' => 'platinum', 'frequency' => 'monthly', 'price' => 100_00]]];
        yield 'amount of the next tier' => [['plan' => ['tier' => 'bronze-company', 'frequency' => 'monthly', 'price' => 300_00], 'billing' => ['vatId' => null] + self::BILLING, 'expectedTotal' => 363_00]];
        yield 'monthly by transfer' => [['billing' => ['vatId' => null] + self::BILLING, 'expectedTotal' => 121_00, 'method' => 'bank-transfer']];
        yield 'invalid email' => [['billing' => ['email' => 'nobody'] + self::BILLING]];
        yield 'unconfirmed email' => [['billing' => ['email' => 'other@beispiel.example', 'vatId' => null] + self::BILLING, 'expectedTotal' => 121_00]];
    }

    public function testNobodyPaysMoreThanTheFormShowed(): void
    {
        // the form showed reverse charge, and VIES has gone down since
        $client = self::client(new JsonMockResponse(['errorWrappers' => [['error' => 'MS_UNAVAILABLE']]]));
        self::signIn($client);
        self::submit($client, ['expectedTotal' => 100_00]);

        self::assertResponseStatusCodeSame(409);
        self::assertNothingSaved();
    }

    public function testSignupRequiresAnAccount(): void
    {
        $client = self::client();
        self::submit($client, []);

        self::assertResponseStatusCodeSame(401);
    }

    public function testRunningSponsorshipIsNotDoubled(): void
    {
        $client = self::client();
        $account = self::signIn($client);
        self::getContainer()->get(Transaction::class)->run(static function () use ($account): void {
            $sponsorship = Sponsorship::start(SponsorshipId::generate(), $account->id, TestPlan::of(Tier::SmallTeam, Frequency::Monthly));
            $sponsorship->periodPaid(new Period(new DateTimeImmutable('-1 day'), new DateTimeImmutable('+30 days')));
            self::getContainer()->get('test.repository_manager')->get(Sponsorship::class)->save($sponsorship);
        });
        self::submit($client, []);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, self::connection()->fetchOne('SELECT COUNT(*) FROM portal_sponsorship'));
    }

    private static function signIn(KernelBrowser $client): TestAccount
    {
        $account = self::createAccount(new BillingDetails(...self::BILLING));
        $client->getCookieJar()->set($account->session);

        return $account;
    }

    /** @param array<string, mixed> $change */
    private static function submit(KernelBrowser $client, array $change): void
    {
        $client->jsonRequest('POST', '/sponsorships', $change + [
            'billing' => self::BILLING,
            'plan' => ['tier' => 'bronze-company', 'frequency' => 'monthly', 'price' => 100_00],
            'oneTimeAmount' => null,
            'expectedTotal' => 100_00,
            'method' => 'card',
        ]);
    }

    /** @return array<mixed> */
    private static function get(string $url, MockResponse $reply): array
    {
        $client = self::client($reply);
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $body = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }

    /** Without a reply, a call to VIES or ip2c.org fails the test. */
    private static function client(MockResponse ...$replies): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient($replies));
        foreach (['event_store', 'personal_data', 'portal_sponsorship', 'account', 'cache_items'] as $table) {
            self::connection()->executeStatement('DELETE FROM ' . $table);
        }

        return $client;
    }

    private static function assertNothingSaved(): void
    {
        self::assertSame(['sponsor.registered', 'access.signed_in'], self::connection()->fetchFirstColumn('SELECT event_name FROM event_store ORDER BY id'));
        self::assertSame(1, self::connection()->fetchOne('SELECT COUNT(*) FROM personal_data'));
    }

    private static function createAccount(BillingDetails $billing): TestAccount
    {
        $container = self::getContainer();

        return TestAccount::create($container->get('test.repository_manager'), $container->get(Transaction::class), $container->get(PersonalDataRepository::class), $billing);
    }

    private static function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}

<?php declare(strict_types = 1);

namespace App\Tests\Integration;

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
        self::submit($client, $change);

        self::assertResponseStatusCodeSame(422, json_encode($change, JSON_THROW_ON_ERROR));
        self::assertNothingSaved();
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidSignups(): iterable
    {
        yield 'neither plan nor amount' => [['plan' => null]];
        yield 'unknown tier' => [['plan' => ['tier' => 'platinum', 'frequency' => 'monthly']]];
        yield 'invalid email' => [['billing' => ['email' => 'nobody'] + self::BILLING]];
    }

    public function testNobodyPaysMoreThanTheFormShowed(): void
    {
        // the form showed reverse charge, and VIES has gone down since
        $client = self::client(new JsonMockResponse(['errorWrappers' => [['error' => 'MS_UNAVAILABLE']]]));
        self::submit($client, ['expectedTotal' => 100_00]);

        self::assertResponseStatusCodeSame(409);
        self::assertNothingSaved();
    }

    /** @param array<string, mixed> $change */
    private static function submit(KernelBrowser $client, array $change): void
    {
        $client->jsonRequest('POST', '/sponsorships', $change + [
            'billing' => self::BILLING,
            'plan' => ['tier' => 'bronze-company', 'frequency' => 'monthly'],
            'oneTimeAmount' => null,
            'expectedTotal' => 100_00,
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
        self::connection()->executeStatement('DELETE FROM event_store');
        self::connection()->executeStatement('DELETE FROM personal_data');

        return $client;
    }

    private static function assertNothingSaved(): void
    {
        self::assertSame(0, self::connection()->fetchOne('SELECT COUNT(*) FROM event_store'));
        self::assertSame(0, self::connection()->fetchOne('SELECT COUNT(*) FROM personal_data'));
    }

    private static function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}

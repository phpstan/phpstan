<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Access\PasskeyStorage;
use App\Access\SessionCookie;
use App\Tests\Authenticator;
use AsyncAws\DynamoDb\DynamoDbClient;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversNothing]
final class AccessTest extends ApiTestCase
{
    private const string REPORT = '/api/report?from=2026-12-01&to=2026-12-02';
    private const string SETUP_CODE = 'test-setup-code';

    private Authenticator $authenticator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authenticator = new Authenticator();
    }

    public function testTheFirstVisitCreatesThePasskeyAndTheNextOneNeedsIt(): void
    {
        self::assertSame(['isSetUp' => false, 'isSignedIn' => false], $this->get('/api/session'));
        $this->client->request('GET', self::REPORT);
        self::assertResponseStatusCodeSame(401);

        $this->setUpPasskey();
        self::assertSame(['isSetUp' => true, 'isSignedIn' => true], $this->get('/api/session'));
        $this->get(self::REPORT);

        $this->client->getCookieJar()->clear();
        self::assertSame(['isSetUp' => true, 'isSignedIn' => false], $this->get('/api/session'));
        $this->client->request('GET', self::REPORT);
        self::assertResponseStatusCodeSame(401);

        $challenge = $this->challenge('/api/session/challenge');
        $this->post('/api/session', ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)]);
        self::assertResponseStatusCodeSame(204);
        $this->get(self::REPORT);
    }

    public function testTheCookieIsOnlyForThisSiteAndLasts28Days(): void
    {
        $this->setUpPasskey();

        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertSame('__Host-analytics', $cookie->getName());
        self::assertTrue($cookie->isSecure());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('strict', $cookie->getSameSite());
        self::assertSame('/', $cookie->getPath());
        self::assertNull($cookie->getDomain());
        self::assertSame('2027-01-30 11:42:10', gmdate('Y-m-d H:i:s', $cookie->getExpiresTime()));
    }

    #[TestWith(['2027-01-30 11:42:09 UTC', 200])]
    #[TestWith(['2027-01-30 11:42:10 UTC', 401])]
    public function testTheSessionEndsAfter28DaysEvenIfTheBrowserStillSendsIt(string $now, int $status): void
    {
        $this->signIn();
        self::mockTime($now);

        $this->client->request('GET', self::REPORT);

        self::assertResponseStatusCodeSame($status);
    }

    public function testSigningOutEndsTheSessionAlsoForACopyOfTheCookie(): void
    {
        $this->signIn();
        $cookie = $this->client->getCookieJar()->get(SessionCookie::NAME);
        self::assertNotNull($cookie);

        $this->client->request('DELETE', '/api/session');
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->client->getCookieJar()->get(SessionCookie::NAME));

        $this->client->getCookieJar()->set($cookie);
        $this->client->request('GET', self::REPORT);
        self::assertResponseStatusCodeSame(401);
    }

    public function testAWrongSetupCodeIsRefused(): void
    {
        $this->post('/api/passkey/challenge', ['setupCode' => 'wrong']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testThereIsOnlyOnePasskey(): void
    {
        $first = $this->challenge('/api/passkey/challenge', ['setupCode' => self::SETUP_CODE]);
        $second = $this->challenge('/api/passkey/challenge', ['setupCode' => self::SETUP_CODE]);
        $this->post('/api/passkey', ['challenge' => $first, 'credential' => $this->authenticator->create($first)]);
        self::assertResponseStatusCodeSame(204);
        $passkey = $this->passkey();

        // started before the first one was saved
        $this->post('/api/passkey', ['challenge' => $second, 'credential' => new Authenticator()->create($second)]);
        self::assertResponseStatusCodeSame(409);
        $this->post('/api/passkey/challenge', ['setupCode' => self::SETUP_CODE]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame($passkey, $this->passkey());
    }

    /** Otherwise anybody could create the passkey without the setup code. */
    public function testASignInChallengeDoesNotRegister(): void
    {
        $challenge = $this->challenge('/api/session/challenge');

        $this->post('/api/passkey', ['challenge' => $challenge, 'credential' => $this->authenticator->create($challenge)]);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->passkey());
    }

    public function testAChallengeWorksOnce(): void
    {
        $this->setUpPasskey();
        $challenge = $this->challenge('/api/session/challenge');
        $payload = ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)];

        $this->post('/api/session', $payload);
        self::assertResponseStatusCodeSame(204);
        $this->post('/api/session', $payload);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAChallengeExpires(): void
    {
        $this->setUpPasskey();
        $challenge = $this->challenge('/api/session/challenge');
        self::mockTime('2027-01-02 11:47:10 UTC');

        $this->post('/api/session', ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnotherPasskeyDoesNotSignIn(): void
    {
        $this->setUpPasskey();
        $this->client->getCookieJar()->clear();
        $challenge = $this->challenge('/api/session/challenge');

        $this->post('/api/session', ['challenge' => $challenge, 'credential' => new Authenticator()->get($challenge)]);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->client->getCookieJar()->get(SessionCookie::NAME));
    }

    public function testKeepsHowManyTimesThePasskeyWasUsed(): void
    {
        $this->setUpPasskey();
        $this->authenticator->counter = 7;
        $challenge = $this->challenge('/api/session/challenge');

        $this->post('/api/session', ['challenge' => $challenge, 'credential' => $this->authenticator->get($challenge)]);

        self::assertStringContainsString('"counter":7', (string) $this->passkey());
    }

    /** Somebody who reads the table cannot sign in with it. */
    public function testTheTableHasNoSecrets(): void
    {
        $this->setUpPasskey();
        $secret = $this->client->getCookieJar()->get(SessionCookie::NAME)?->getValue() ?? '';
        $items = iterator_to_array(self::getContainer()->get(DynamoDbClient::class)->scan(['TableName' => self::TABLE])->getItems());

        $ids = array_map(static fn (array $item) => $item['id']->getS(), $items);
        sort($ids);
        self::assertNotSame('', $secret);
        self::assertSame(['passkey', 'session#' . hash('sha256', $secret)], $ids);
    }

    private function setUpPasskey(): void
    {
        $challenge = $this->challenge('/api/passkey/challenge', ['setupCode' => self::SETUP_CODE]);
        $this->post('/api/passkey', ['challenge' => $challenge, 'credential' => $this->authenticator->create($challenge)]);
        self::assertResponseStatusCodeSame(204);
    }

    private function passkey(): ?string
    {
        return self::getContainer()->get(PasskeyStorage::class)->find();
    }

    /** @param array<string, string> $payload */
    private function challenge(string $path, array $payload = []): string
    {
        $this->post($path, $payload);
        self::assertResponseIsSuccessful();
        $challenge = $this->json()['challenge'] ?? null;
        self::assertIsString($challenge);

        return $challenge;
    }

    /** @param array<string, string> $payload */
    private function post(string $path, array $payload): void
    {
        $this->client->jsonRequest('POST', $path, $payload);
    }

    /** @return array<mixed> */
    private function get(string $path): array
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    /** @return array<mixed> */
    private function json(): array
    {
        return (array) json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}

<?php declare(strict_types = 1);

namespace App\Tests\Unit\Access;

use App\Access\InvalidPasskey;
use App\Access\PasskeyVerifier;
use App\Tests\Authenticator;
use Closure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PasskeyVerifier::class)]
final class PasskeyVerifierTest extends TestCase
{
    private PasskeyVerifier $verifier;

    protected function setUp(): void
    {
        $this->verifier = new PasskeyVerifier('https://analytics.example.com');
    }

    #[DataProvider('keyTypes')]
    public function testSignsInWithTheRegisteredPasskey(int $keyType): void
    {
        $authenticator = new Authenticator(type: $keyType);

        $passkey = $this->verifier->register($authenticator->create('first'), 'first');

        self::assertSame($passkey, $this->verifier->signIn($authenticator->get('second'), 'second', $passkey));
    }

    /** @return iterable<string, array{int}> */
    public static function keyTypes(): iterable
    {
        yield 'ES256' => [OPENSSL_KEYTYPE_EC];
        yield 'RS256' => [OPENSSL_KEYTYPE_RSA];
    }

    /** As during development. */
    public function testTheDomainHasNoPort(): void
    {
        $verifier = new PasskeyVerifier('http://localhost:5173');
        $authenticator = new Authenticator('http://localhost:5173', 'localhost');

        self::assertSame('localhost', $verifier->domain);
        self::assertStringContainsString('"rpId":"localhost"', $verifier->register($authenticator->create('challenge'), 'challenge'));
    }

    /** A copy of a security key would have to repeat a number. */
    public function testEachUseMustHaveAHigherNumber(): void
    {
        $authenticator = new Authenticator();
        $authenticator->counter = 5;
        $registered = $this->verifier->register($authenticator->create('challenge'), 'challenge');
        $authenticator->counter = 6;
        $used = $this->verifier->signIn($authenticator->get('challenge'), 'challenge', $registered);

        self::assertStringContainsString('"counter":5', $registered);
        self::assertStringContainsString('"counter":6', $used);
        $this->expectException(InvalidPasskey::class);
        $this->verifier->signIn($authenticator->get('challenge'), 'challenge', $used);
    }

    /** @param Closure(Authenticator): mixed $change */
    #[DataProvider('mistakes')]
    public function testRefusesToRegister(Closure $change, string $challenge = 'challenge'): void
    {
        $authenticator = new Authenticator();
        $change($authenticator);

        $this->expectException(InvalidPasskey::class);
        $this->verifier->register($authenticator->create($challenge), 'challenge');
    }

    /** @param Closure(Authenticator): mixed $change */
    #[DataProvider('mistakes')]
    #[DataProvider('signInMistakes')]
    public function testRefusesToSignIn(Closure $change, string $challenge = 'challenge'): void
    {
        $authenticator = new Authenticator();
        $passkey = $this->verifier->register($authenticator->create('challenge'), 'challenge');
        $change($authenticator);

        $this->expectException(InvalidPasskey::class);
        $this->verifier->signIn($authenticator->get($challenge), 'challenge', $passkey);
    }

    /** @return iterable<string, array{0: Closure(Authenticator): mixed, 1?: string}> */
    public static function mistakes(): iterable
    {
        yield 'another challenge' => [static fn () => null, 'another'];
        yield 'another site' => [static fn (Authenticator $it) => $it->origin = 'https://example.org'];
        yield 'a subdomain' => [static fn (Authenticator $it) => $it->origin = 'https://other.analytics.example.com'];
        yield 'another port' => [static fn (Authenticator $it) => $it->origin = 'https://analytics.example.com:8443'];
        yield 'without TLS' => [static fn (Authenticator $it) => $it->origin = 'http://analytics.example.com'];
        yield 'a passkey of another domain' => [static fn (Authenticator $it) => $it->domain = 'example.com'];
        yield 'without a fingerprint or PIN' => [static fn (Authenticator $it) => $it->verifiesUser = false];
    }

    /** @return iterable<string, array{Closure(Authenticator): mixed}> */
    public static function signInMistakes(): iterable
    {
        yield 'another user' => [static fn (Authenticator $it) => $it->user = 'guest'];
        yield 'no user' => [static fn (Authenticator $it) => $it->user = null];
    }

    public function testRefusesAnotherKeyWithTheSameId(): void
    {
        $passkey = $this->verifier->register(new Authenticator()->create('challenge'), 'challenge');

        $this->expectException(InvalidPasskey::class);
        $this->verifier->signIn(new Authenticator()->get('challenge'), 'challenge', $passkey);
    }

    public function testDoesNotMixUpBothCeremonies(): void
    {
        $authenticator = new Authenticator();
        $passkey = $this->verifier->register($authenticator->create('challenge'), 'challenge');

        foreach ([
            fn () => $this->verifier->register($authenticator->get('challenge'), 'challenge'),
            fn () => $this->verifier->signIn($authenticator->create('challenge'), 'challenge', $passkey),
        ] as $mixedUp) {
            try {
                $mixedUp();
                self::fail('The credential was accepted.');
            } catch (InvalidPasskey $e) {
                self::assertSame('The passkey was refused: The credential is for the other ceremony.', $e->getMessage());
            }
        }
    }

    #[DataProvider('malformedCredentials')]
    public function testRefusesAMalformedCredential(string $credential): void
    {
        $passkey = $this->verifier->register(new Authenticator()->create('challenge'), 'challenge');

        foreach ([
            fn () => $this->verifier->register($credential, 'challenge'),
            fn () => $this->verifier->signIn($credential, 'challenge', $passkey),
        ] as $malformed) {
            try {
                $malformed();
                self::fail('The credential was accepted.');
            } catch (InvalidPasskey $e) {
                self::assertNotNull($e->getPrevious());
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function malformedCredentials(): iterable
    {
        yield 'not JSON' => ['passkey'];
        yield 'not an object' => ['1'];
        yield 'nothing inside' => ['{}'];
        yield 'wrong type inside' => ['{"id":"YQ","rawId":"YQ","type":"public-key","response":{"signature":1}}'];
        yield 'not CBOR' => ['{"id":"YQ","rawId":"YQ","type":"public-key","response":{"clientDataJSON":"e30","attestationObject":"YQ"}}'];
    }
}

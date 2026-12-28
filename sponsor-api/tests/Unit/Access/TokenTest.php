<?php declare(strict_types = 1);

namespace App\Tests\Unit\Access;

use App\Access\SessionCookie;
use App\Access\SignedInSponsor;
use App\Access\Token;
use App\Sponsor\SponsorId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Token::class)]
#[CoversClass(SessionCookie::class)]
#[CoversClass(SignedInSponsor::class)]
#[UsesClass(SponsorId::class)]
final class TokenTest extends TestCase
{
    private const string ID = '01941f29-7c00-7000-8000-000000000001';

    public function testSurvivesTheTripToTheBrowser(): void
    {
        $token = Token::generate(SponsorId::fromString(self::ID));
        $returned = Token::fromString($token->toString());

        self::assertNotNull($returned);
        self::assertSame(self::ID, $returned->sponsorId->toString());
        self::assertSame($token->hash(), $returned->hash());
        self::assertNotSame($token->hash(), Token::generate(SponsorId::fromString(self::ID))->hash());
    }

    public function testHashDoesNotRevealTheSecret(): void
    {
        $token = Token::fromString(self::ID . '.' . str_repeat('ab', 32));

        self::assertNotNull($token);
        self::assertSame(hash('sha256', str_repeat('ab', 32)), $token->hash());
    }

    #[TestWith([''])]
    #[TestWith([self::ID])]
    #[TestWith([self::ID . '.abc'])]
    #[TestWith(['x' . self::ID . '.abababababababababababababababababababababababababababababababab'])]
    #[TestWith([self::ID . '.abababababababababababababababababababababababababababababababab0'])]
    #[TestWith([self::ID . ".abababababababababababababababababababababababababababababababab\n"])]
    public function testRefusesWhatWeNeverMade(string $token): void
    {
        self::assertNull(Token::fromString($token));
    }

    public function testCookie(): void
    {
        $token = Token::generate(SponsorId::fromString(self::ID));
        $cookie = SessionCookie::create($token, new DateTimeImmutable('2027-01-01T12:00:00Z'));

        self::assertSame(
            ['__Host-sponsor', $token->toString(), new DateTimeImmutable('2027-01-31T12:00:00Z')->getTimestamp(), '/', null, true, true, 'strict'],
            [$cookie->getName(), $cookie->getValue(), $cookie->getExpiresTime(), $cookie->getPath(), $cookie->getDomain(), $cookie->isSecure(), $cookie->isHttpOnly(), $cookie->getSameSite()],
        );

        $deleted = SessionCookie::delete();
        self::assertSame(['__Host-sponsor', null, 1, true], [$deleted->getName(), $deleted->getValue(), $deleted->getExpiresTime(), $deleted->isSecure()]);
    }

    public function testSignedInSponsor(): void
    {
        $sponsor = new SignedInSponsor(SponsorId::fromString(self::ID));

        self::assertSame('sponsor-' . self::ID, $sponsor->getUserIdentifier());
        self::assertSame(['ROLE_SPONSOR'], $sponsor->getRoles());
    }
}

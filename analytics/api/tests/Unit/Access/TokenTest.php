<?php declare(strict_types = 1);

namespace App\Tests\Unit\Access;

use App\Access\Token;
use App\Access\TokenPurpose;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Token::class)]
#[CoversClass(TokenPurpose::class)]
final class TokenTest extends TestCase
{
    #[DataProvider('purposes')]
    public function testIsValidUntilItExpires(TokenPurpose $purpose, string $lastValid, string $expired): void
    {
        $token = Token::issue($purpose, new DateTimeImmutable('2027-01-02 11:42:10 UTC'));

        self::assertSame($purpose, $token->purpose);
        self::assertTrue($token->isValid(new DateTimeImmutable($lastValid)));
        self::assertFalse($token->isValid(new DateTimeImmutable($expired)));
    }

    /** @return iterable<string, array{TokenPurpose, string, string}> */
    public static function purposes(): iterable
    {
        yield 'session' => [TokenPurpose::Session, '2027-01-30 11:42:09 UTC', '2027-01-30 11:42:10 UTC'];
        yield 'registration' => [TokenPurpose::Registration, '2027-01-02 11:47:09 UTC', '2027-01-02 11:47:10 UTC'];
        yield 'sign-in' => [TokenPurpose::SignIn, '2027-01-02 11:47:09 UTC', '2027-01-02 11:47:10 UTC'];
    }

    public function testCannotBeGuessed(): void
    {
        $first = Token::issue(TokenPurpose::Session, new DateTimeImmutable());
        $second = Token::issue(TokenPurpose::Session, new DateTimeImmutable());

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $first->secret);
        self::assertNotSame($first->secret, $second->secret);
    }

    public function testKeepsOnlyTheHash(): void
    {
        self::assertSame('2bb80d537b1da3e38bd30361aa855686bde0eacd7162fef6a25fe97bf527a25b', Token::hash('secret'));
    }
}

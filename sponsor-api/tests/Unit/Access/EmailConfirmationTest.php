<?php declare(strict_types = 1);

namespace App\Tests\Unit\Access;

use App\Access\EmailConfirmation;
use App\Sponsor\BillingDetails;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmailConfirmation::class)]
#[UsesClass(BillingDetails::class)]
final class EmailConfirmationTest extends TestCase
{
    public function testRequest(): void
    {
        self::assertEquals(
            new EmailConfirmation('id-1', 'a@example.com', null, 0, new DateTimeImmutable('2027-01-01T12:15:00Z')),
            EmailConfirmation::request('id-1', 'a@example.com', new DateTimeImmutable('2027-01-01T12:00:00Z')),
        );
    }

    #[DataProvider('attempts')]
    public function testIsConfirmed(bool $expected, ?string $codeHash, int $attempts, string $email, string $code, string $now): void
    {
        $confirmation = new EmailConfirmation('id-1', 'a@example.com', $codeHash, $attempts, new DateTimeImmutable('2027-01-01T12:15:00Z'));
        $billing = new BillingDetails('A', $email, 'Street 1', 'City', '10115', 'DE', null);

        self::assertSame($expected, $confirmation->isConfirmed($billing, $code, 'key', new DateTimeImmutable($now)));
    }

    /** @return iterable<string, array{bool, ?string, int, string, string, string}> */
    public static function attempts(): iterable
    {
        $hash = hash_hmac('sha256', 'id-1012345', 'key');
        $inTime = '2027-01-01T12:14:59Z';

        yield 'last attempt in the last second' => [true, $hash, 5, 'a@example.com', '012345', $inTime];
        yield 'sixth attempt' => [false, $hash, 6, 'a@example.com', '012345', $inTime];
        yield 'too late' => [false, $hash, 1, 'a@example.com', '012345', '2027-01-01T12:15:00Z'];
        yield 'wrong code' => [false, $hash, 1, 'a@example.com', '012346', $inTime];
        yield 'another address' => [false, $hash, 1, 'b@example.com', '012345', $inTime];
        yield 'code of another confirmation' => [false, hash_hmac('sha256', 'id-2012345', 'key'), 1, 'a@example.com', '012345', $inTime];
        yield 'hash made without the key' => [false, hash_hmac('sha256', 'id-1012345', ''), 1, 'a@example.com', '012345', $inTime];
        yield 'no code was sent' => [false, null, 1, 'a@example.com', '', $inTime];
    }
}

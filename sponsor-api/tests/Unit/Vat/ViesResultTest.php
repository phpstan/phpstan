<?php declare(strict_types = 1);

namespace App\Tests\Unit\Vat;

use App\Vat\ViesAnswer;
use App\Vat\ViesResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ViesResult::class)]
final class ViesResultTest extends TestCase
{
    /** @param array<mixed> $reply */
    #[DataProvider('replies')]
    public function testReadsTheReply(array $reply, ViesAnswer $answer, ?string $consultationNumber): void
    {
        $result = ViesResult::fromReply($reply);

        self::assertSame($answer, $result->answer);
        self::assertSame($consultationNumber, $result->consultationNumber);
    }

    /** @return iterable<string, array{array<mixed>, ViesAnswer, ?string}> */
    public static function replies(): iterable
    {
        yield 'registered' => [['valid' => true, 'requestIdentifier' => 'WAPIAAAAY1'], ViesAnswer::Registered, 'WAPIAAAAY1'];
        yield 'registered, without a number' => [['valid' => true, 'requestIdentifier' => ''], ViesAnswer::Registered, null];
        yield 'registered, number missing' => [['valid' => true], ViesAnswer::Registered, null];
        yield 'not registered' => [['valid' => false, 'requestIdentifier' => 'WAPIAAAAY1'], ViesAnswer::NotRegistered, null];
        yield 'wrong format' => [self::error('INVALID_INPUT'), ViesAnswer::NotRegistered, null];
        yield 'member state is down' => [self::error('MS_UNAVAILABLE'), ViesAnswer::Unavailable, null];
        yield 'our own VAT ID refused' => [self::error('INVALID_REQUESTER_INFO'), ViesAnswer::Unavailable, null];
        yield 'something else' => [[], ViesAnswer::Unavailable, null];
    }

    /** @return array<mixed> */
    private static function error(string $error): array
    {
        return ['actionSucceed' => false, 'errorWrappers' => [['error' => $error]]];
    }
}

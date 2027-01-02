<?php declare(strict_types = 1);

namespace App\Tests\Unit\Access;

use App\Access\SetupCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SetupCode::class)]
final class SetupCodeTest extends TestCase
{
    public function testMatchesOnlyItself(): void
    {
        $code = new SetupCode('correct');

        self::assertTrue($code->matches('correct'));
        self::assertFalse($code->matches('wrong'));
        self::assertFalse($code->matches(''));
    }

    public function testNothingMatchesAMissingCode(): void
    {
        self::assertFalse(new SetupCode('')->matches(''));
    }
}

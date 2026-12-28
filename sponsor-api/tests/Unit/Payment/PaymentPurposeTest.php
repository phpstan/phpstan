<?php declare(strict_types = 1);

namespace App\Tests\Unit\Payment;

use App\Payment\PaymentPurpose;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentPurpose::class)]
final class PaymentPurposeTest extends TestCase
{
    #[TestWith([PaymentPurpose::OneTime, true])]
    #[TestWith([PaymentPurpose::FirstPeriod, true])]
    #[TestWith([PaymentPurpose::Renewal, false])]
    #[TestWith([PaymentPurpose::Change, false])]
    public function testStartsSponsorship(PaymentPurpose $purpose, bool $expected): void
    {
        self::assertSame($expected, $purpose->startsSponsorship());
    }
}

<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsor\PaymentMethod;
use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\RenewalNotice;
use App\Sponsorship\Tier;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;

#[CoversClass(RenewalNotice::class)]
#[UsesNamespace('App')]
final class RenewalNoticeTest extends TestCase
{
    #[DataProvider('cases')]
    public function testOf(Frequency $frequency, ?PaymentMethod $method, bool $addsVat, ?RenewalNotice $expected): void
    {
        self::assertSame($expected, RenewalNotice::of(new Plan(Tier::SmallTeam, $frequency, 360_00), $method, $addsVat, new DateTimeImmutable('2027-02-01T12:00:00Z')));
    }

    /** @return iterable<string, array{Frequency, ?PaymentMethod, bool, ?RenewalNotice}> */
    public static function cases(): iterable
    {
        $valid = PaymentMethod::card('pm_1', 'visa', '4242', 2, 2027);
        $expired = PaymentMethod::card('pm_1', 'visa', '4242', 1, 2027);

        yield 'annual' => [Frequency::Annual, $valid, false, RenewalNotice::Renews];
        yield 'annual by debit' => [Frequency::Annual, PaymentMethod::sepaDebit('pm_2', '3000'), false, RenewalNotice::Renews];
        yield 'annual with new VAT' => [Frequency::Annual, $valid, true, null];
        yield 'monthly' => [Frequency::Monthly, $valid, false, null];
        yield 'monthly with new VAT' => [Frequency::Monthly, $valid, true, null];
        yield 'annual, expired card' => [Frequency::Annual, $expired, false, RenewalNotice::CardExpires];
        yield 'monthly, expired card' => [Frequency::Monthly, $expired, false, RenewalNotice::CardExpires];
        yield 'expired card and new VAT' => [Frequency::Annual, $expired, true, RenewalNotice::CardExpires];
        yield 'unknown payment method' => [Frequency::Monthly, null, false, null];
    }
}

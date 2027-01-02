<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsorship\BankTransfer;
use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\Tier;
use App\Tests\TestPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BankTransfer::class)]
#[UsesClass(Plan::class)]
#[UsesClass(Tier::class)]
#[UsesClass(Frequency::class)]
final class BankTransferTest extends TestCase
{
    #[TestWith([Tier::SmallTeam, Frequency::Annual, 'DE', false], 'too small')]
    #[TestWith([Tier::BronzeCompany, Frequency::Annual, 'DE', true])]
    #[TestWith([Tier::GoldCompany, Frequency::Annual, 'CZ', true])]
    #[TestWith([Tier::GoldCompany, Frequency::Monthly, 'DE', false], 'monthly')]
    #[TestWith([Tier::BronzeCompany, Frequency::Annual, 'CH', true], 'SEPA outside the EU')]
    #[TestWith([Tier::BronzeCompany, Frequency::Annual, 'US', false], 'outside SEPA')]
    public function testIsAvailable(Tier $tier, Frequency $frequency, string $country, bool $expected): void
    {
        self::assertSame($expected, BankTransfer::isAvailable(TestPlan::of($tier, $frequency), $country));
    }
}

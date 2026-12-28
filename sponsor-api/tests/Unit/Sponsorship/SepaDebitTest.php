<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\SepaDebit;
use App\Sponsorship\Tier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SepaDebit::class)]
#[UsesClass(Plan::class)]
final class SepaDebitTest extends TestCase
{
    #[TestWith([Frequency::Annual, 60_00, 'DE', true])]
    #[TestWith([Frequency::Annual, 8264_00, 'NL', true], '€9,999.44 with VAT')]
    #[TestWith([Frequency::Annual, 8265_00, 'NL', false], '€10,000.65 with VAT')]
    #[TestWith([Frequency::Monthly, 60_00, 'DE', false], 'monthly')]
    #[TestWith([Frequency::Annual, 60_00, 'CZ', false], 'where it is not common')]
    public function testIsAvailable(Frequency $frequency, int $price, string $country, bool $expected): void
    {
        self::assertSame($expected, SepaDebit::isAvailable(new Plan(Tier::GoldCompany, $frequency, $price), $country));
    }
}

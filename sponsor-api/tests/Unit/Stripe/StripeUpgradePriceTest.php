<?php declare(strict_types = 1);

namespace App\Tests\Unit\Stripe;

use App\Sponsorship\UpgradePrice;
use App\Stripe\StripeUpgradePrice;
use App\Vat\Price;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Stripe\Invoice;
use UnexpectedValueException;

#[CoversClass(StripeUpgradePrice::class)]
#[CoversClass(UpgradePrice::class)]
#[UsesClass(Price::class)]
#[UsesClass(VatTreatment::class)]
final class StripeUpgradePriceTest extends TestCase
{
    /** Bronze from monthly to annual on 11 January, as the sandbox calculated it. */
    public function testFromStripe(): void
    {
        $upgrade = StripeUpgradePrice::fromStripe(Invoice::constructFrom(['total_excluding_tax' => 1_099_42, 'lines' => ['object' => 'list', 'data' => [
            ['object' => 'line_item', 'amount' => -69_35, 'period' => ['start' => 1799625600, 'end' => 1801483200]],
            ['object' => 'line_item', 'amount' => 1_168_77, 'period' => ['start' => 1799625600, 'end' => 1830340800]],
        ]]]), VatTreatment::Czech);

        self::assertSame([1_099_42, 230_88, 1_330_30], [$upgrade->price->net, $upgrade->price->vat, $upgrade->price->total]);
        self::assertSame(69_35, $upgrade->unused);
        self::assertEquals(new DateTimeImmutable('2028-01-01T12:00:00Z'), $upgrade->paidUntil);
    }

    public function testUpgradeHasToCostSomething(): void
    {
        $this->expectException(UnexpectedValueException::class);

        StripeUpgradePrice::fromStripe(Invoice::constructFrom(['total' => 0, 'total_excluding_tax' => null, 'lines' => ['object' => 'list', 'data' => [
            ['object' => 'line_item', 'amount' => 0, 'period' => ['start' => 1799625600, 'end' => 1801483200]],
        ]]]), VatTreatment::Czech);
    }

    public function testWithoutTaxes(): void
    {
        $upgrade = StripeUpgradePrice::fromStripe(Invoice::constructFrom(['total' => 70_00, 'total_excluding_tax' => null, 'lines' => ['object' => 'list', 'data' => [
            ['object' => 'line_item', 'amount' => 100_00, 'period' => ['start' => 1799625600, 'end' => 1801483200]],
        ]]]), VatTreatment::ReverseCharge);

        self::assertSame([70_00, 30_00], [$upgrade->price->total, $upgrade->unused]);
    }
}

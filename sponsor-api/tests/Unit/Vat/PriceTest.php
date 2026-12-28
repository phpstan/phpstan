<?php declare(strict_types = 1);

namespace App\Tests\Unit\Vat;

use App\Vat\Price;
use App\Vat\VatTreatment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Price::class)]
#[CoversClass(VatTreatment::class)]
final class PriceTest extends TestCase
{
    #[TestWith([VatTreatment::Czech, 5_00, 1_05, 6_05])]
    #[TestWith([VatTreatment::EuropeanUnion, 1200_00, 252_00, 1452_00])]
    #[TestWith([VatTreatment::ReverseCharge, 1200_00, 0, 1200_00])]
    #[TestWith([VatTreatment::OutsideEuropeanUnion, 50_00, 0, 50_00])]
    public function testAddsVat(VatTreatment $treatment, int $net, int $vat, int $total): void
    {
        $price = Price::of($net, $treatment);

        self::assertSame([$net, $vat, $total], [$price->net, $price->vat, $price->total]);
    }

    public function testFormat(): void
    {
        self::assertSame('€7,260.00', Price::format(7260_00));
        self::assertSame('€6.05', Price::format(6_05));
    }
}

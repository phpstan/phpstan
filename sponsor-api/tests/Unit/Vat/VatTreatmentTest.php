<?php declare(strict_types = 1);

namespace App\Tests\Unit\Vat;

use App\Vat\VatTreatment;
use App\Vat\ViesAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(VatTreatment::class)]
final class VatTreatmentTest extends TestCase
{
    /** @param list<string> $tags */
    #[DataProvider('customers')]
    public function testDecide(string $country, ?ViesAnswer $vies, VatTreatment $treatment, int $rate, array $tags): void
    {
        $decided = VatTreatment::decide($country, $vies);

        self::assertSame($treatment, $decided);
        self::assertSame($rate, $decided->rate());
        self::assertSame($tags, $decided->invoiceTags());
    }

    /** @return iterable<string, array{string, ?ViesAnswer, VatTreatment, int, list<string>}> */
    public static function customers(): iterable
    {
        yield 'Czech' => ['CZ', null, VatTreatment::Czech, 21, ['customer-cz']];
        yield 'Czech with a confirmed VAT ID' => ['CZ', ViesAnswer::Registered, VatTreatment::Czech, 21, ['customer-cz']];
        yield 'EU business' => ['DE', ViesAnswer::Registered, VatTreatment::ReverseCharge, 0, ['customer-eu', 'reverse-charge']];
        yield 'EU with an unknown VAT ID' => ['DE', ViesAnswer::NotRegistered, VatTreatment::EuropeanUnion, 21, ['customer-eu']];
        yield 'EU while VIES is down' => ['DE', ViesAnswer::Unavailable, VatTreatment::EuropeanUnion, 21, ['customer-eu']];
        yield 'EU without a VAT ID' => ['GR', null, VatTreatment::EuropeanUnion, 21, ['customer-eu']];
        yield 'outside the EU' => ['US', null, VatTreatment::OutsideEuropeanUnion, 0, ['customer-non-eu']];
        yield 'United Kingdom' => ['GB', ViesAnswer::Registered, VatTreatment::OutsideEuropeanUnion, 0, ['customer-non-eu']];
    }

    public function testVatIsAddedButNotRemovedInTheMiddleOfAPeriod(): void
    {
        self::assertSame(VatTreatment::EuropeanUnion, VatTreatment::EuropeanUnion->afterPayingAs(VatTreatment::ReverseCharge));
        self::assertSame(VatTreatment::EuropeanUnion, VatTreatment::ReverseCharge->afterPayingAs(VatTreatment::EuropeanUnion));
        self::assertSame(VatTreatment::Czech, VatTreatment::Czech->afterPayingAs(VatTreatment::EuropeanUnion));
    }

    public function testAsksViesOnlyAboutVatIdsFromOtherEuCountries(): void
    {
        self::assertTrue(VatTreatment::needsVies('SK', 'SK2020000000'));
        self::assertFalse(VatTreatment::needsVies('SK', null));
        self::assertFalse(VatTreatment::needsVies('CZ', 'CZ12345678'));
        self::assertFalse(VatTreatment::needsVies('US', '12-3456789'));
    }

    #[DataProvider('treatments')]
    public function testIsReadFromInvoiceTags(VatTreatment $treatment): void
    {
        self::assertSame($treatment, VatTreatment::fromInvoiceTags(['phpstan-sponsorship', ...$treatment->invoiceTags()]));
    }

    /** @return iterable<array{VatTreatment}> */
    public static function treatments(): iterable
    {
        foreach (VatTreatment::cases() as $treatment) {
            yield [$treatment];
        }
    }

    public function testUnknownTags(): void
    {
        $this->expectException(UnexpectedValueException::class);

        VatTreatment::fromInvoiceTags(['phpstan-sponsorship']);
    }
}

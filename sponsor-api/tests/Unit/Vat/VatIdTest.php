<?php declare(strict_types = 1);

namespace App\Tests\Unit\Vat;

use App\Vat\VatId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(VatId::class)]
final class VatIdTest extends TestCase
{
    #[TestWith(['DE', 'DE123456789', 'DE', '123456789'])]
    #[TestWith(['DE', '123456789', 'DE', '123456789'])]
    #[TestWith(['NL', ' nl 8574.36-274 b01 ', 'NL', '857436274B01'])]
    #[TestWith(['IE', '1234567+A', 'IE', '1234567+A'])]
    #[TestWith(['GR', 'EL094259216', 'EL', '094259216'])]
    #[TestWith(['GR', '094259216', 'EL', '094259216'])]
    #[TestWith(['DE', 'FR40303265045', 'DE', 'FR40303265045'])]
    public function testIsSplitForVies(string $country, string $input, string $prefix, string $number): void
    {
        $vatId = VatId::fromInput($country, $input);

        self::assertSame($prefix, $vatId->prefix);
        self::assertSame($number, $vatId->number);
        self::assertSame($prefix . $number, $vatId->toString());
    }
}

<?php declare(strict_types = 1);

namespace App\Tests\Unit\Vat;

use App\Vat\VatNotice;
use App\Vat\VatTreatment;
use App\Vat\ViesAnswer;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(VatNotice::class)]
#[UsesClass(VatTreatment::class)]
final class VatNoticeTest extends TestCase
{
    #[DataProvider('cases')]
    public function testIsDue(VatTreatment $charged, VatTreatment $next, ViesAnswer $vies, string $now, bool $expected): void
    {
        self::assertSame($expected, VatNotice::isDue($charged, $next, $vies, new DateTimeImmutable('2027-02-01T12:00:00Z'), new DateTimeImmutable($now)));
    }

    /** @return iterable<string, array{VatTreatment, VatTreatment, ViesAnswer, string, bool}> */
    public static function cases(): iterable
    {
        $free = VatTreatment::ReverseCharge;
        $taxed = VatTreatment::EuropeanUnion;

        yield 'not registered, at once' => [$free, $taxed, ViesAnswer::NotRegistered, '2027-01-18T12:00:00Z', true];
        yield 'no answer, too early' => [$free, $taxed, ViesAnswer::Unavailable, '2027-01-25T11:59:59Z', false];
        yield 'no answer, a week before' => [$free, $taxed, ViesAnswer::Unavailable, '2027-01-25T12:00:00Z', true];
        yield 'pays VAT already' => [$taxed, $taxed, ViesAnswer::NotRegistered, '2027-01-30T12:00:00Z', false];
        yield 'confirmed' => [$free, $free, ViesAnswer::Registered, '2027-01-30T12:00:00Z', false];
        yield 'VAT goes away' => [$taxed, $free, ViesAnswer::Registered, '2027-01-30T12:00:00Z', false];
    }
}

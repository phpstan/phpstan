<?php declare(strict_types = 1);

namespace App\Tests\Unit\Invoicing;

use App\Invoicing\SubjectDraft;
use App\Sponsor\BillingDetails;
use App\Sponsor\SponsorId;
use App\Vat\VatId;
use App\Vat\VatTreatment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SubjectDraft::class)]
#[UsesClass(BillingDetails::class)]
#[UsesClass(VatId::class)]
final class SubjectDraftTest extends TestCase
{
    private const string ID = '01941f29-7c00-7000-8000-000000000002';

    #[DataProvider('vatIds')]
    public function testBody(string $country, ?string $vatId, VatTreatment $treatment, ?string $expected): void
    {
        $billing = new BillingDetails('Company', 'billing@example.com', 'Street 1', 'City', '10115', $country, $vatId);

        self::assertSame([
            'custom_id' => self::ID,
            'name' => 'Company',
            'email' => 'billing@example.com',
            'street' => 'Street 1',
            'city' => 'City',
            'zip' => '10115',
            'country' => $country,
            'vat_no' => $expected,
        ], SubjectDraft::body(SponsorId::fromString(self::ID), $billing, $treatment));
    }

    /** @return iterable<string, array{string, ?string, VatTreatment, ?string}> */
    public static function vatIds(): iterable
    {
        yield 'confirmed, written without the prefix' => ['GR', '123 456 789', VatTreatment::ReverseCharge, 'EL123456789'];
        yield 'Czech' => ['CZ', 'cz12345678', VatTreatment::Czech, 'CZ12345678'];
        yield 'not confirmed' => ['DE', 'DE999', VatTreatment::EuropeanUnion, null];
        yield 'outside the EU, as typed' => ['CH', 'CHE-123.456.789 MWST', VatTreatment::OutsideEuropeanUnion, 'CHE-123.456.789 MWST'];
        yield 'none' => ['CZ', null, VatTreatment::Czech, null];
    }
}

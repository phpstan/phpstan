<?php declare(strict_types = 1);

namespace App\Tests\Unit\Invoicing;

use App\Invoicing\FakturoidGenerator;
use App\Invoicing\InvoiceFields;
use App\Invoicing\TransferDraft;
use App\Sponsorship\Frequency;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Sponsorship\TransferUpgrade;
use App\Tests\TestPlan;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;

#[CoversClass(TransferDraft::class)]
#[CoversClass(InvoiceFields::class)]
#[CoversClass(FakturoidGenerator::class)]
#[UsesNamespace('App')]
final class TransferDraftTest extends TestCase
{
    private const string ID = '01941f29-7c00-7000-8000-000000000001';

    public function testGenerator(): void
    {
        self::assertSame([
            'custom_id' => self::ID,
            'name' => 'PHPStan Sponsorship ' . self::ID,
            'start_date' => '2027-01-01',
            'months_period' => 12,
            'proforma' => true,
            'send_email' => false,
            'due' => 14,
            'payment_method' => 'bank',
            'iban_visibility' => 'always',
            'subject_id' => 7,
            'bank_account_id' => 8,
            'currency' => 'EUR',
            'language' => 'en',
            'lines' => [[
                'name' => 'PHPStan Sponsorship: Bronze Company Sponsor, #d#. #m#. #y# - #d#. #m#. #y+1#',
                'quantity' => 1,
                'unit_price' => 1200,
                'vat_rate' => 0,
            ]],
            'vat_price_mode' => 'without_vat',
            'transferred_tax_liability' => true,
            'supply_code' => 3,
            'oss' => 'disabled',
            'note' => 'Invoice is in the reverse charge mode. The buyer is obligated to fill in the VAT amounts and pay the tax.',
            'tags' => ['phpstan-sponsorship', 'bronze-company', 'customer-eu', 'reverse-charge'],
        ], self::draft(VatTreatment::ReverseCharge)->generator(SponsorshipId::fromString(self::ID), 7, 8, '2027-01-01'));
    }

    public function testUpdateReplacesTheLine(): void
    {
        $body = self::draft(VatTreatment::EuropeanUnion)->update(7, 8, 9);

        self::assertSame([['id' => 9, 'name' => 'PHPStan Sponsorship: Bronze Company Sponsor, #d#. #m#. #y# - #d#. #m#. #y+1#', 'quantity' => 1, 'unit_price' => 1200, 'vat_rate' => 21]], $body['lines']);
        self::assertSame(['', 14], [$body['note'], $body['due']]);
    }

    /** @param list<string> $tags */
    #[TestWith([1200_00, ['customer-eu', 'bronze-company', 'phpstan-sponsorship'], true], 'in any order')]
    #[TestWith([1200_00, ['phpstan-sponsorship', 'bronze-company', 'customer-eu', 'reverse-charge'], false], 'other VAT')]
    #[TestWith([1200_00, ['phpstan-sponsorship', 'bronze-company'], false], 'missing')]
    #[TestWith([1300_00, ['phpstan-sponsorship', 'bronze-company', 'customer-eu'], false], 'other amount')]
    public function testMatches(int $netAmount, array $tags, bool $expected): void
    {
        self::assertSame($expected, self::draft(VatTreatment::EuropeanUnion)->matches(new FakturoidGenerator(1, 2, $netAmount, $tags, true)));
    }

    public function testUpgrade(): void
    {
        $upgrade = TransferUpgrade::of(
            TestPlan::of(Tier::BronzeCompany, Frequency::Annual),
            TestPlan::of(Tier::SilverCompany, Frequency::Annual),
            new DateTimeImmutable('2027-04-11T00:00:00Z'),
            new DateTimeImmutable('2028-01-01T00:00:00Z'),
        );
        $body = TransferDraft::upgrade('reference', $upgrade, VatTreatment::Czech, 7, 8);

        self::assertSame(['proforma', 'reference', 14, 'bank', 'always', 7, 8], [$body['document_type'], $body['custom_id'], $body['due'], $body['payment_method'], $body['iban_visibility'], $body['subject_id'], $body['bank_account_id']]);
        self::assertSame(['phpstan-sponsorship', 'silver-company', 'customer-cz'], $body['tags']);
        self::assertSame([[
            'name' => 'PHPStan Sponsorship: Silver Company Sponsor, April 11th, 2027 - January 1st, 2028, less the unused time of the previous plan',
            'quantity' => 1,
            'unit_price' => 1742.47,
            'vat_rate' => 21,
        ]], $body['lines']);
    }

    private static function draft(VatTreatment $treatment): TransferDraft
    {
        return new TransferDraft(TestPlan::of(Tier::BronzeCompany, Frequency::Annual), $treatment);
    }
}

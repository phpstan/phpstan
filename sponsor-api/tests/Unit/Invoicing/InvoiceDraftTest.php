<?php declare(strict_types = 1);

namespace App\Tests\Unit\Invoicing;

use App\Invoicing\InvoiceDraft;
use App\Invoicing\InvoiceFields;
use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\PaymentId;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use App\Sponsor\SponsorId;
use App\Sponsorship\Period;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvoiceDraft::class)]
#[CoversClass(InvoiceFields::class)]
#[CoversClass(Period::class)]
#[UsesNamespace('App')]
final class InvoiceDraftTest extends TestCase
{
    public function testReverseCharge(): void
    {
        $period = new Period(new DateTimeImmutable('2026-12-31T23:30:00Z'), new DateTimeImmutable('2027-12-31T23:30:00Z'));
        // half past midnight in Prague
        $draft = InvoiceDraft::of(
            self::requested(VatTreatment::ReverseCharge, Tier::GoldCompany, 6000_00, $period),
            new PaymentSucceeded(new DateTimeImmutable('2026-12-31T23:30:05Z'), PaymentMethodType::Card, 'ch_1'),
        );

        self::assertSame('2027-01-01', $draft->paidOn);
        self::assertSame(['phpstan-sponsorship', 'gold-company', 'customer-eu', 'reverse-charge'], $draft->tags);
        self::assertSame([
            'custom_id' => 'in_1',
            'issued_on' => '2027-01-01',
            'taxable_fulfillment_due' => '2027-01-01',
            'due' => 0,
            'payment_method' => 'card',
            'hide_bank_account' => true,
            'subject_id' => 7,
            'bank_account_id' => 8,
            'currency' => 'EUR',
            'language' => 'en',
            'lines' => [[
                'name' => 'PHPStan Sponsorship: Gold Company Sponsor, December 31st, 2026 - December 31st, 2027',
                'quantity' => 1,
                'unit_price' => 6000,
                'vat_rate' => 0,
            ]],
            'vat_price_mode' => 'without_vat',
            'transferred_tax_liability' => true,
            'supply_code' => 3,
            'oss' => 'disabled',
            'note' => 'Invoice has already been paid. Invoice is in the reverse charge mode. The buyer is obligated to fill in the VAT amounts and pay the tax.',
            'tags' => ['phpstan-sponsorship', 'gold-company', 'customer-eu', 'reverse-charge'],
        ], $draft->body(7, 8));
    }

    public function testOneTimeWithVat(): void
    {
        $draft = InvoiceDraft::of(
            self::requested(VatTreatment::Czech, null, 50_00, null, PaymentPurpose::OneTime),
            new PaymentSucceeded(new DateTimeImmutable('2027-07-01T12:00:00Z'), PaymentMethodType::SepaDebit, 'py_1'),
        );
        $body = $draft->body(7, 8);

        self::assertSame(['phpstan-sponsorship', 'one-time', 'customer-cz'], $draft->tags);
        self::assertSame([['name' => 'One-time PHPStan Sponsorship', 'quantity' => 1, 'unit_price' => 50, 'vat_rate' => 21]], $body['lines']);
        self::assertSame([false, null], [$body['transferred_tax_liability'], $body['supply_code']]);
        self::assertSame('Invoice has already been paid.', $body['note']);
        self::assertSame('bank', $body['payment_method']);
    }

    public function testUpgrade(): void
    {
        $period = new Period(new DateTimeImmutable('2027-01-16T00:00:00Z'), new DateTimeImmutable('2027-02-01T12:00:00Z'));
        $draft = InvoiceDraft::of(
            self::requested(VatTreatment::Czech, Tier::BronzeCompany, 37_26, $period, PaymentPurpose::Change),
            new PaymentSucceeded(new DateTimeImmutable('2027-01-16T10:00:00Z'), PaymentMethodType::Card, 'ch_1'),
        );

        self::assertSame([[
            'name' => 'PHPStan Sponsorship: Bronze Company Sponsor, January 16th, 2027 - February 1st, 2027, less the unused time of the previous plan',
            'quantity' => 1,
            'unit_price' => 37.26,
            'vat_rate' => 21,
        ]], $draft->body(7, 8)['lines']);
    }

    private static function requested(VatTreatment $treatment, ?Tier $tier, int $net, ?Period $period, PaymentPurpose $purpose = PaymentPurpose::FirstPeriod): PaymentRequested
    {
        return new PaymentRequested(
            PaymentId::fromString('in_1'),
            SponsorId::fromString('01941f29-7c00-7000-8000-000000000002'),
            SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001'),
            $purpose,
            $tier,
            $net,
            $net,
            $treatment,
            $period,
        );
    }
}

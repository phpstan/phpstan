<?php declare(strict_types = 1);

namespace App\Tests\Unit\Invoicing;

use App\Invoicing\Event\CreditNoteIssued;
use App\Invoicing\Event\DocumentPdfStored;
use App\Invoicing\Event\InvoiceIssued;
use App\Invoicing\Event\InvoiceSettled;
use App\Invoicing\PortalInvoice;
use App\Payment\Event\PaymentAbandoned;
use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentReverted;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\PaymentId;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use App\Sponsor\SponsorId;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;

#[CoversClass(PortalInvoice::class)]
#[UsesNamespace('App')]
final class PortalInvoiceTest extends TestCase
{
    private const string SPONSOR_ID = '01941f29-7c00-7000-8000-000000000002';

    public function testPaymentAndInvoiceFillTheRowInAnyOrder(): void
    {
        $id = PaymentId::fromString('in_1');
        $payment = [
            new PaymentRequested(
                $id,
                SponsorId::fromString(self::SPONSOR_ID),
                SponsorshipId::generate(),
                PaymentPurpose::OneTime,
                null,
                50_00,
                60_50,
                VatTreatment::Czech,
                null,
            ),
            // already the next day in Prague
            new PaymentSucceeded(new DateTimeImmutable('2026-12-28T23:30:00Z'), PaymentMethodType::Card, 'ch_1'),
        ];
        $invoice = [
            new InvoiceIssued($id, 1, '2026-0001', VatTreatment::Czech, []),
            new InvoiceSettled('2026-12-29'),
            new DocumentPdfStored(1, 'in_1.pdf'),
        ];

        $expected = new PortalInvoice('in_1', self::SPONSOR_ID, 60_50, '2026-12-29', '2026-0001', 'in_1.pdf');
        self::assertEquals($expected, self::project(new PortalInvoice('in_1'), ...$payment, ...$invoice));
        self::assertEquals($expected, self::project(new PortalInvoice('in_1'), ...$invoice, ...$payment));
    }

    public function testInvoiceIssuedAgainAfterItsPaymentWasReverted(): void
    {
        $paid = new PortalInvoice('fakturoid-1', self::SPONSOR_ID, 1452_00, '2026-12-28', '2026-0001', 'fakturoid-1-2.pdf');
        $reverted = $paid->after(new PaymentReverted());
        self::assertEquals(new PortalInvoice('fakturoid-1', self::SPONSOR_ID, 1452_00, null, '2026-0001', 'fakturoid-1-2.pdf'), $reverted);

        // the stored PDF is of the deleted invoice
        self::assertEquals(
            new PortalInvoice('fakturoid-1', self::SPONSOR_ID, 1452_00, null, '2026-0002', null),
            $reverted->after(new InvoiceIssued(PaymentId::ofFakturoidInvoice(1), 3, '2026-0002', VatTreatment::Czech, [])),
        );
    }

    public function testNobodyWaitsForAWrittenOffProforma(): void
    {
        $id = PaymentId::ofFakturoidInvoice(1);
        $requested = new PaymentRequested(
            $id,
            SponsorId::fromString(self::SPONSOR_ID),
            SponsorshipId::generate(),
            PaymentPurpose::FirstPeriod,
            Tier::BronzeCompany,
            1200_00,
            1452_00,
            VatTreatment::Czech,
            null,
            '2027-01-11',
        );

        $open = new PortalInvoice('fakturoid-1')->after($requested);
        self::assertEquals(new PortalInvoice('fakturoid-1', self::SPONSOR_ID, 1452_00, dueOn: '2027-01-11'), $open);
        self::assertEquals(new PortalInvoice('fakturoid-1', self::SPONSOR_ID, 1452_00), $open->after(new PaymentAbandoned()));
    }

    public function testCreditNoteIsNegative(): void
    {
        $creditNote = new CreditNoteIssued(SponsorId::fromString(self::SPONSOR_ID), 're_1', 50, '2027-0002', 20_00, '2027-02-01', 're_1.pdf');

        self::assertEquals(
            new PortalInvoice('re_1', self::SPONSOR_ID, -20_00, '2027-02-01', '2027-0002', 're_1.pdf', 'in_1'),
            PortalInvoice::ofCreditNote('in_1', $creditNote),
        );
    }

    private static function project(PortalInvoice $row, object ...$events): PortalInvoice
    {
        return array_reduce($events, static fn (PortalInvoice $row, object $event) => $row->after($event), $row);
    }
}

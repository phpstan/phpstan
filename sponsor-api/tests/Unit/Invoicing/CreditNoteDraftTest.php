<?php declare(strict_types = 1);

namespace App\Tests\Unit\Invoicing;

use App\Invoicing\CreditNoteDraft;
use App\Invoicing\Event\CreditNoteIssued;
use App\Invoicing\FakturoidInvoice;
use App\Invoicing\Invoice;
use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\MoneyReturned;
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

#[CoversClass(CreditNoteDraft::class)]
#[CoversClass(PaymentMethodType::class)]
#[UsesNamespace('App')]
final class CreditNoteDraftTest extends TestCase
{
    public function testFirstOneCorrectsTheInvoice(): void
    {
        $draft = self::draft(VatTreatment::ReverseCharge, Tier::SmallTeam, PaymentMethodType::SepaDebit);

        self::assertSame('2027-02-01', $draft->issuedOn);
        self::assertSame([
            'document_type' => 'correction',
            'correction_id' => 42,
            'custom_id' => 're_1',
            'issued_on' => '2027-02-01',
            'taxable_fulfillment_due' => '2027-02-01',
            'due' => 0,
            'payment_method' => 'bank',
            'hide_bank_account' => true,
            'vat_price_mode' => 'from_total_with_vat',
            'subject_id' => 7,
            'bank_account_id' => 8,
            'currency' => 'EUR',
            'language' => 'en',
            'lines' => [['name' => 'Refund of invoice 2027-0001', 'quantity' => 1, 'unit_price' => -100.5, 'vat_rate' => 0]],
            'transferred_tax_liability' => true,
            'supply_code' => 3,
            'oss' => 'disabled',
            'note' => 'The money has already been returned. Invoice is in the reverse charge mode. The buyer is obligated to fill in the VAT amounts and pay the tax.',
            'tags' => ['phpstan-sponsorship', 'small-team', 'customer-eu', 'reverse-charge'],
        ], $draft->body(self::invoice(), 7, 8));
    }

    public function testNextOneIsAnOrdinaryInvoice(): void
    {
        $invoice = self::invoice();
        $invoice->creditNoteIssued(new CreditNoteIssued(SponsorId::generate(), 're_0', 50, '2027-0002', 20_00, '2027-01-15', 're_0.pdf'));
        $body = self::draft(VatTreatment::Czech, null, PaymentMethodType::Card)->body($invoice, 7, 8);

        self::assertArrayNotHasKey('document_type', $body);
        self::assertArrayNotHasKey('correction_id', $body);
        self::assertSame([['name' => 'Refund of invoice 2027-0001', 'quantity' => 1, 'unit_price' => -100.5, 'vat_rate' => 21]], $body['lines']);
        self::assertSame(['card', 'from_total_with_vat'], [$body['payment_method'], $body['vat_price_mode']]);
        self::assertSame(['phpstan-sponsorship', 'one-time', 'customer-cz'], $body['tags']);
    }

    private static function invoice(): Invoice
    {
        return Invoice::issue(PaymentId::fromString('in_1'), new FakturoidInvoice(42, '2027-0001'), VatTreatment::Czech, []);
    }

    private static function draft(VatTreatment $treatment, ?Tier $tier, PaymentMethodType $method): CreditNoteDraft
    {
        return CreditNoteDraft::of(
            new PaymentRequested(PaymentId::fromString('in_1'), SponsorId::generate(), SponsorshipId::generate(), PaymentPurpose::OneTime, $tier, 300_00, 300_00, $treatment, null),
            new PaymentSucceeded(new DateTimeImmutable('2027-01-01T00:00:00Z'), $method, 'ch_1'),
            're_1',
            // half past midnight in Prague
            new MoneyReturned(100_50, new DateTimeImmutable('2027-01-31T23:30:00Z'), false),
        );
    }
}

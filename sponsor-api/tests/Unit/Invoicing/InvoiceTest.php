<?php declare(strict_types = 1);

namespace App\Tests\Unit\Invoicing;

use App\Email\SendPaymentEmail;
use App\Invoicing\Event\DocumentPdfStored;
use App\Invoicing\Event\InvoiceIssued;
use App\Invoicing\Event\InvoiceNumberShared;
use App\Invoicing\Event\InvoiceSettled;
use App\Invoicing\FakturoidInvoice;
use App\Invoicing\Invoice;
use App\Invoicing\InvoiceTask;
use App\Payment\PaymentId;
use App\Vat\VatTreatment;
use LogicException;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\PhpUnit\Test\AggregateRootTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Invoice::class)]
#[CoversClass(FakturoidInvoice::class)]
#[CoversClass(SendPaymentEmail::class)]
#[CoversClass(DocumentPdfStored::class)]
#[CoversClass(InvoiceIssued::class)]
#[CoversClass(InvoiceNumberShared::class)]
#[CoversClass(InvoiceSettled::class)]
final class InvoiceTest extends AggregateRootTestCase
{
    /** @return class-string<AggregateRoot> */
    protected function aggregateClass(): string
    {
        return Invoice::class;
    }

    public function testIssue(): void
    {
        $this
            ->when(static fn () => Invoice::issue(PaymentId::fromString('in_1'), new FakturoidInvoice(42, '2027-0001'), VatTreatment::Czech, ['customer-cz']))
            ->then(self::issued());
    }

    public function testTasksFollowOneAnother(): void
    {
        $this
            ->given(self::issued())
            ->when(static function (Invoice $invoice): void {
                self::assertNull($invoice->pdfPath());
                self::assertSame([42, '2027-0001'], [$invoice->fakturoidId(), $invoice->number()]);
                self::assertSame(InvoiceTask::Settle, $invoice->nextTask());
                $invoice->settled('2027-01-01');
                self::assertSame(InvoiceTask::ShareNumber, $invoice->nextTask());
                $invoice->numberShared();
                self::assertSame(InvoiceTask::StorePdf, $invoice->nextTask());
                $invoice->pdfStored('in_1.pdf');
                self::assertNull($invoice->nextTask());
                self::assertSame('in_1.pdf', $invoice->pdfPath());
                self::assertEquals(new SendPaymentEmail('in_1', 42, '2027-0001', 'in_1.pdf'), $invoice->nextMessage());
            })
            ->then(new InvoiceSettled('2027-01-01'), new InvoiceNumberShared('2027-0001'), new DocumentPdfStored(42, 'in_1.pdf'));
    }

    public function testNothingFollowsBeforeThePdf(): void
    {
        $this
            ->given(self::issued())
            ->when(static fn (Invoice $invoice) => $invoice->nextMessage())
            ->expectsException(LogicException::class);
    }

    public function testNothingIsRecordedTwice(): void
    {
        $this
            ->given(self::issued(), new InvoiceSettled('2027-01-01'), new InvoiceNumberShared('2027-0001'), new DocumentPdfStored(42, 'in_1.pdf'))
            ->when(static function (Invoice $invoice): void {
                $invoice->settled('2027-01-02');
                $invoice->numberShared();
                $invoice->pdfStored('other.pdf');
            })
            ->then();
    }

    public function testAnotherInvoiceReplacesADeletedOne(): void
    {
        $this
            ->given(self::issued(), new DocumentPdfStored(42, 'in_1-42.pdf'))
            ->when(static function (Invoice $invoice): void {
                $invoice->issuedAgain(new FakturoidInvoice(42, '2027-0001'), VatTreatment::Czech, ['customer-cz']);
                self::assertSame('in_1-42.pdf', $invoice->pdfPath());
                $invoice->issuedAgain(new FakturoidInvoice(43, '2027-0002'), VatTreatment::EuropeanUnion, ['customer-eu']);
                self::assertNull($invoice->pdfPath());
                $invoice->pdfStored('in_1-43.pdf');
                self::assertEquals(new SendPaymentEmail('in_1', 43, '2027-0002', 'in_1-43.pdf'), $invoice->nextMessage());
            })
            ->then(new InvoiceIssued(PaymentId::fromString('in_1'), 43, '2027-0002', VatTreatment::EuropeanUnion, ['customer-eu']), new DocumentPdfStored(43, 'in_1-43.pdf'));
    }

    private static function issued(): InvoiceIssued
    {
        return new InvoiceIssued(PaymentId::fromString('in_1'), 42, '2027-0001', VatTreatment::Czech, ['customer-cz']);
    }
}

<?php declare(strict_types = 1);

namespace App\Tests\Unit\Invoicing;

use App\Invoicing\Event\DocumentPdfStored;
use App\Invoicing\Event\InvoiceIssued;
use App\Invoicing\Event\InvoiceNumberShared;
use App\Invoicing\Event\InvoiceSettled;
use App\Invoicing\FakturoidInvoice;
use App\Invoicing\Invoice;
use App\Invoicing\InvoiceTask;
use App\Payment\PaymentId;
use App\Vat\VatTreatment;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\PhpUnit\Test\AggregateRootTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Invoice::class)]
#[CoversClass(FakturoidInvoice::class)]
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
                self::assertSame([42, '2027-0001'], [$invoice->fakturoidId(), $invoice->number()]);
                self::assertSame(InvoiceTask::Settle, $invoice->nextTask());
                $invoice->settled('2027-01-01');
                self::assertSame(InvoiceTask::ShareNumber, $invoice->nextTask());
                $invoice->numberShared();
                self::assertSame(InvoiceTask::StorePdf, $invoice->nextTask());
                $invoice->pdfStored('in_1.pdf');
                self::assertNull($invoice->nextTask());
            })
            ->then(new InvoiceSettled('2027-01-01'), new InvoiceNumberShared('2027-0001'), new DocumentPdfStored(42, 'in_1.pdf'));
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

    private static function issued(): InvoiceIssued
    {
        return new InvoiceIssued(PaymentId::fromString('in_1'), 42, '2027-0001', VatTreatment::Czech, ['customer-cz']);
    }
}

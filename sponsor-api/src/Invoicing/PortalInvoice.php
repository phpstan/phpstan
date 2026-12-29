<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Invoicing\Event\CreditNoteIssued;
use App\Invoicing\Event\DocumentPdfStored;
use App\Invoicing\Event\InvoiceIssued;
use App\Payment\Event\PaymentAbandoned;
use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentReverted;
use App\Payment\Event\PaymentSucceeded;
use DateTimeZone;

/**
 * A row of the portal's Invoices tab: the invoice of a payment, or a credit note. The payment and its invoice are two streams, and a rebuild may read either first.
 *
 * The portal lists it once it is paid and has a number.
 */
final readonly class PortalInvoice
{
    /**
     * @param string $id of the payment, or of the refund or the dispute that a credit note is for
     * @param ?int $total euro cents, negative on a credit note
     * @param ?string $paidOn the day in Prague, as YYYY-MM-DD
     * @param ?string $creditedPaymentId set on a credit note
     * @param ?string $dueOn of a proforma invoice, as YYYY-MM-DD; null when nobody waits for the money
     */
    public function __construct(
        public string $id,
        public ?string $sponsorId = null,
        public ?int $total = null,
        public ?string $paidOn = null,
        public ?string $number = null,
        public ?string $pdfPath = null,
        public ?string $creditedPaymentId = null,
        public ?string $dueOn = null,
    )
    {
    }

    public static function ofCreditNote(string $paymentId, CreditNoteIssued $event): self
    {
        return new self($event->reversalId, $event->sponsorId->toString(), -$event->amount, $event->issuedOn, $event->number, $event->pdfPath, $paymentId);
    }

    public function after(object $event): self
    {
        return match ($event::class) {
            PaymentRequested::class => clone($this, ['sponsorId' => $event->sponsorId->toString(), 'total' => $event->totalAmount, 'dueOn' => $event->dueOn]),
            PaymentSucceeded::class => clone($this, ['paidOn' => $event->paidAt->setTimezone(new DateTimeZone('Europe/Prague'))->format('Y-m-d')]),
            PaymentReverted::class => clone($this, ['paidOn' => null]),
            PaymentAbandoned::class => clone($this, ['dueOn' => null]),
            InvoiceIssued::class => clone($this, ['number' => $event->number, 'pdfPath' => null]),
            DocumentPdfStored::class => clone($this, ['pdfPath' => $event->path]),
            default => $this,
        };
    }
}

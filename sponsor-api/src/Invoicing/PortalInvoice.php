<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Invoicing\Event\DocumentPdfStored;
use App\Invoicing\Event\InvoiceIssued;
use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentReverted;
use App\Payment\Event\PaymentSucceeded;
use DateTimeZone;

/**
 * A row of the portal's Invoices tab. The payment and its invoice are two streams, and a rebuild may read either first.
 *
 * The portal lists it once it is paid and has a number.
 */
final readonly class PortalInvoice
{
    /**
     * @param ?int $total euro cents
     * @param ?string $paidOn the day in Prague, as YYYY-MM-DD
     */
    public function __construct(
        public string $paymentId,
        public ?string $sponsorId = null,
        public ?int $total = null,
        public ?string $paidOn = null,
        public ?string $number = null,
        public ?string $pdfPath = null,
    )
    {
    }

    public function after(object $event): self
    {
        return match ($event::class) {
            PaymentRequested::class => clone($this, ['sponsorId' => $event->sponsorId->toString(), 'total' => $event->totalAmount]),
            PaymentSucceeded::class => clone($this, ['paidOn' => $event->paidAt->setTimezone(new DateTimeZone('Europe/Prague'))->format('Y-m-d')]),
            PaymentReverted::class => clone($this, ['paidOn' => null]),
            InvoiceIssued::class => clone($this, ['number' => $event->number, 'pdfPath' => null]),
            DocumentPdfStored::class => clone($this, ['pdfPath' => $event->path]),
            default => $this,
        };
    }
}

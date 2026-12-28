<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Infrastructure\Projection\Projector;
use App\Invoicing\Event\CreditNoteIssued;
use Patchlevel\EventSourcing\Message\Message;
use Patchlevel\EventSourcing\Store\Header\StreamNameHeader;

final readonly class PortalInvoiceProjector implements Projector
{
    private const string PAYMENT_PREFIX = 'payment-';

    private const string INVOICE_PREFIX = 'invoice-';

    public function __construct(private PortalInvoiceRepository $repository)
    {
    }

    public function project(Message $message): void
    {
        $stream = $message->header(StreamNameHeader::class)->streamName;
        $id = $this->idIn($stream, self::PAYMENT_PREFIX) ?? $this->idIn($stream, self::INVOICE_PREFIX);
        $event = $message->event();
        if ($id !== null && $event instanceof CreditNoteIssued) {
            $this->repository->save(PortalInvoice::ofCreditNote($id, $event));
        } elseif ($id !== null) {
            $this->repository->save(($this->repository->find($id) ?? new PortalInvoice($id))->after($event));
        }
    }

    /** The rest of the row comes from the other stream. */
    public function reset(string $stream): void
    {
        $paymentId = $this->idIn($stream, self::PAYMENT_PREFIX);
        if ($paymentId !== null) {
            $this->repository->forgetPayment($paymentId);
        }

        $invoiceId = $this->idIn($stream, self::INVOICE_PREFIX);
        if ($invoiceId !== null) {
            $this->repository->forgetInvoice($invoiceId);
        }
    }

    private function idIn(string $stream, string $prefix): ?string
    {
        return str_starts_with($stream, $prefix) ? substr($stream, strlen($prefix)) : null;
    }
}

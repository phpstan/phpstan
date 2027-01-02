<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Email\SendPaymentEmail;
use App\Invoicing\Event\CreditNoteIssued;
use App\Invoicing\Event\DocumentPdfStored;
use App\Invoicing\Event\InvoiceIssued;
use App\Invoicing\Event\InvoiceNumberShared;
use App\Invoicing\Event\InvoiceSettled;
use App\Payment\PaymentId;
use App\Vat\VatTreatment;
use LogicException;
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Aggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

/** The Fakturoid invoice of one payment. Each step happens once, so an interrupted one can be repeated. */
#[Aggregate('invoice')]
final class Invoice extends BasicAggregateRoot
{
    #[Id]
    private PaymentId $id;

    private int $fakturoidId;

    private string $number;

    private bool $settled = false;

    private bool $numberShared = false;

    private ?string $pdfPath = null;

    /** @var array<string, CreditNoteIssued> by the ID of the refund or the dispute in Stripe */
    private array $creditNotes = [];

    /** @param list<string> $tags */
    public static function issue(PaymentId $paymentId, FakturoidInvoice $issued, VatTreatment $vatTreatment, array $tags): self
    {
        $self = new self();
        $self->recordThat(new InvoiceIssued($paymentId, $issued->id, $issued->number, $vatTreatment, $tags));

        return $self;
    }

    /**
     * Deleting the invoice in Fakturoid takes the payment back from a proforma invoice, and the next payment gets another one.
     *
     * @param list<string> $tags
     */
    public function issuedAgain(FakturoidInvoice $issued, VatTreatment $vatTreatment, array $tags): void
    {
        if ($this->fakturoidId !== $issued->id) {
            $this->recordThat(new InvoiceIssued($this->id, $issued->id, $issued->number, $vatTreatment, $tags));
        }
    }

    public function fakturoidId(): int
    {
        return $this->fakturoidId;
    }

    public function number(): string
    {
        return $this->number;
    }

    /** Null until we have it. */
    public function pdfPath(): ?string
    {
        return $this->pdfPath;
    }

    /** What to do about an invoice paid through Stripe. The PDF comes after the settlement, because it shows the invoice as paid. */
    public function nextTask(): ?InvoiceTask
    {
        return match (true) {
            !$this->settled => InvoiceTask::Settle,
            !$this->numberShared => InvoiceTask::ShareNumber,
            $this->pdfPath === null => InvoiceTask::StorePdf,
            default => null,
        };
    }

    /** What to do once nothing is left to do about the invoice. */
    public function nextMessage(): SendPaymentEmail
    {
        return new SendPaymentEmail($this->id->toString(), $this->fakturoidId, $this->number, $this->pdfPath ?? throw new LogicException('Store the PDF first.'));
    }

    public function settled(string $paidOn): void
    {
        if (!$this->settled) {
            $this->recordThat(new InvoiceSettled($paidOn));
        }
    }

    public function numberShared(): void
    {
        if (!$this->numberShared) {
            $this->recordThat(new InvoiceNumberShared($this->number));
        }
    }

    public function pdfStored(string $path): void
    {
        if ($this->pdfPath === null) {
            $this->recordThat(new DocumentPdfStored($this->fakturoidId, $path));
        }
    }

    /** @param string $reversalId of the refund or the dispute in Stripe */
    public function creditNote(string $reversalId): ?CreditNoteIssued
    {
        return $this->creditNotes[$reversalId] ?? null;
    }

    /** Fakturoid corrects an invoice only once. */
    public function isCorrected(): bool
    {
        return $this->creditNotes !== [];
    }

    public function creditNoteIssued(CreditNoteIssued $creditNote): void
    {
        if (!isset($this->creditNotes[$creditNote->reversalId])) {
            $this->recordThat($creditNote);
        }
    }

    #[Apply]
    protected function applyIssued(InvoiceIssued $event): void
    {
        $this->id = $event->paymentId;
        $this->fakturoidId = $event->fakturoidId;
        $this->number = $event->number;
        $this->pdfPath = null;
    }

    #[Apply(InvoiceSettled::class)]
    protected function applySettled(): void
    {
        $this->settled = true;
    }

    #[Apply(InvoiceNumberShared::class)]
    protected function applyNumberShared(): void
    {
        $this->numberShared = true;
    }

    #[Apply]
    protected function applyPdfStored(DocumentPdfStored $event): void
    {
        $this->pdfPath = $event->path;
    }

    #[Apply]
    protected function applyCreditNoteIssued(CreditNoteIssued $event): void
    {
        $this->creditNotes[$event->reversalId] = $event;
    }
}

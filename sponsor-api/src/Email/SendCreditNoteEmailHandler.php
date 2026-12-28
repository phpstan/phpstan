<?php declare(strict_types = 1);

namespace App\Email;

use App\Invoicing\Invoice;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use League\Flysystem\FilesystemOperator;
use LogicException;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler]
final readonly class SendCreditNoteEmailHandler
{
    /** @var Repository<Payment> */
    private Repository $payments;

    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<Invoice> */
    private Repository $invoices;

    public function __construct(
        RepositoryManager $repositories,
        private PersonalDataRepository $personalData,
        private FilesystemOperator $invoicesStorage,
        private EmailClient $emails,
    )
    {
        $this->payments = $repositories->get(Payment::class);
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->invoices = $repositories->get(Invoice::class);
    }

    public function __invoke(SendCreditNoteEmail $message): void
    {
        $this->emails->sendOnce(EmailId::ofCreditNote($message->reversalId), function () use ($message): Email {
            $id = PaymentId::fromString($message->paymentId);
            $payment = $this->payments->load($id);
            $invoice = $this->invoices->load($id);
            $creditNote = $invoice->creditNote($message->reversalId) ?? throw new LogicException('Issue the credit note first.');

            return CreditNoteEmail::create(
                $this->personalData->billingDetails($this->sponsors->load($payment->details()->sponsorId)->detailsId()),
                $payment->details(),
                $invoice->number(),
                $creditNote,
                $payment->returned()[$message->reversalId]->isDispute,
                $this->invoicesStorage->read($creditNote->pdfPath),
            );
        });
    }
}

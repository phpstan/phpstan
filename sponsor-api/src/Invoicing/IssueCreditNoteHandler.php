<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Email\SendCreditNoteEmail;
use App\Infrastructure\Database\Transaction;
use App\Invoicing\Event\CreditNoteIssued;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use League\Flysystem\FilesystemOperator;
use LogicException;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/** Each step may be repeated. As with IssueInvoice, two must not run for one payment at the same time. */
#[AsMessageHandler]
final readonly class IssueCreditNoteHandler
{
    /** @var Repository<Payment> */
    private Repository $payments;

    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<Invoice> */
    private Repository $invoices;

    public function __construct(
        RepositoryManager $repositories,
        private IssueInvoiceHandler $issueInvoice,
        private Transaction $transaction,
        private PersonalDataRepository $personalData,
        private FakturoidClient $fakturoid,
        private FilesystemOperator $invoicesStorage,
        private MessageBusInterface $bus,
        #[Autowire(env: 'int:FAKTUROID_BANK_ACCOUNT_ID')]
        private int $bankAccountId,
    )
    {
        $this->payments = $repositories->get(Payment::class);
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->invoices = $repositories->get(Invoice::class);
    }

    public function __invoke(IssueCreditNote $message): void
    {
        // the money may go back before the invoice is issued
        ($this->issueInvoice)(new IssueInvoice($message->paymentId));
        $id = PaymentId::fromString($message->paymentId);
        if ($this->invoices->load($id)->creditNote($message->reversalId) === null) {
            $creditNote = $this->issue($this->payments->load($id), $this->invoices->load($id), $message->reversalId);
            $this->transaction->run(function () use ($id, $creditNote): void {
                $invoice = $this->invoices->load($id);
                $invoice->creditNoteIssued($creditNote);
                $this->invoices->save($invoice);
            });
        }

        $this->bus->dispatch(new SendCreditNoteEmail($message->paymentId, $message->reversalId));
    }

    private function issue(Payment $payment, Invoice $invoice, string $reversalId): CreditNoteIssued
    {
        $request = $payment->details();
        $returned = $payment->returned()[$reversalId] ?? throw new LogicException(sprintf('%s returned no money.', $reversalId));
        $draft = CreditNoteDraft::of($request, $payment->receipt(), $reversalId, $returned);
        $issued = $this->fakturoid->findInvoice($reversalId);
        if ($issued === null) {
            $billing = $this->personalData->billingDetails($this->sponsors->load($request->sponsorId)->detailsId());
            $subjectId = $this->fakturoid->saveSubject($request->sponsorId, SubjectDraft::body($request->sponsorId, $billing, $request->vatTreatment));
            $issued = $this->fakturoid->createInvoice($draft->body($invoice, $subjectId, $this->bankAccountId));
        }

        $this->fakturoid->settleInvoice($issued->id, $draft->issuedOn);
        $path = $reversalId . '.pdf';
        $this->invoicesStorage->write($path, $this->fakturoid->downloadPdf($issued->id));

        return new CreditNoteIssued($request->sponsorId, $reversalId, $issued->id, $issued->number, $returned->amount, $draft->issuedOn, $path);
    }
}

<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Infrastructure\Database\Transaction;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Stripe\StripeInvoiceClient;
use Closure;
use League\Flysystem\FilesystemOperator;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Goes on where an interrupted attempt stopped.
 *
 * Two of these must not run for one payment at the same time, because Fakturoid would create two invoices.
 */
#[AsMessageHandler]
final readonly class IssueInvoiceHandler
{
    /** @var Repository<Payment> */
    private Repository $payments;

    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<Invoice> */
    private Repository $invoices;

    public function __construct(
        RepositoryManager $repositories,
        private Transaction $transaction,
        private PersonalDataRepository $personalData,
        private FakturoidClient $fakturoid,
        private StripeInvoiceClient $stripe,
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

    public function __invoke(IssueInvoice $message): void
    {
        $id = PaymentId::fromString($message->paymentId);
        $payment = $this->payments->load($id);
        $draft = InvoiceDraft::of($payment->details(), $payment->receipt());
        if (!$this->invoices->has($id)) {
            $this->issue($payment, $draft);
        }

        $invoice = $this->invoices->load($id);
        while (($task = $invoice->nextTask()) !== null) {
            $record = match ($task) {
                InvoiceTask::Settle => $this->settle($invoice, $draft),
                InvoiceTask::ShareNumber => $this->shareNumber($id, $invoice),
                InvoiceTask::StorePdf => $this->storePdf($id, $invoice),
            };
            $this->transaction->run(function () use ($id, $record): void {
                $invoice = $this->invoices->load($id);
                $record($invoice);
                $this->invoices->save($invoice);
            });
            $invoice = $this->invoices->load($id);
        }

        $this->bus->dispatch($invoice->nextMessage());
    }

    private function issue(Payment $payment, InvoiceDraft $draft): void
    {
        $request = $payment->details();
        $sponsor = $this->sponsors->load($request->sponsorId);
        $issued = $this->fakturoid->findInvoice($request->id->toString());
        if ($issued === null) {
            $billing = $this->personalData->billingDetails($sponsor->detailsId());
            $subjectId = $this->fakturoid->saveSubject($request->sponsorId, SubjectDraft::body($request->sponsorId, $billing, $request->vatTreatment));
            $issued = $this->fakturoid->createInvoice($draft->body($subjectId, $this->bankAccountId));
        }

        $this->transaction->run(function () use ($request, $issued, $draft): void {
            $this->invoices->save(Invoice::issue($request->id, $issued, $request->vatTreatment, $draft->tags));
        });
    }

    /** @return Closure(Invoice): void */
    private function settle(Invoice $invoice, InvoiceDraft $draft): Closure
    {
        $this->fakturoid->settleInvoice($invoice->fakturoidId(), $draft->paidOn);

        return static fn (Invoice $invoice) => $invoice->settled($draft->paidOn);
    }

    /** @return Closure(Invoice): void */
    private function shareNumber(PaymentId $id, Invoice $invoice): Closure
    {
        $this->stripe->shareInvoiceNumber($id, $invoice->number());

        return static fn (Invoice $invoice) => $invoice->numberShared();
    }

    /** @return Closure(Invoice): void */
    private function storePdf(PaymentId $id, Invoice $invoice): Closure
    {
        $path = $id->toString() . '.pdf';
        $this->invoicesStorage->write($path, $this->fakturoid->downloadPdf($invoice->fakturoidId()));

        return static fn (Invoice $invoice) => $invoice->pdfStored($path);
    }
}

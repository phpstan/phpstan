<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Email\SendEndingEmail;
use App\Infrastructure\Database\Transaction;
use App\Payment\Payment;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Sponsorship\EndReason;
use App\Sponsorship\PortalSponsorship;
use App\Sponsorship\PortalSponsorshipRepository;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRepository;
use App\Vat\VatIdCheckHandler;
use App\Vat\VatTreatment;
use DateTimeZone;
use League\Flysystem\FilesystemOperator;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Asks Fakturoid for what the sponsorship needs, and records what happened there. Repeating it changes nothing.
 *
 * Two of these must not run for one sponsorship at the same time, because Fakturoid would create two invoices.
 */
#[AsMessageHandler]
final readonly class SyncTransferHandler
{
    private const int FIRST_INVOICE_ATTEMPTS = 15;

    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<Payment> */
    private Repository $payments;

    /** @var Repository<Invoice> */
    private Repository $invoices;

    public function __construct(
        RepositoryManager $repositories,
        private PortalSponsorshipRepository $portal,
        private SponsorshipRepository $sponsorships,
        private Transaction $transaction,
        private PersonalDataRepository $personalData,
        private VatIdCheckHandler $vatIds,
        private FakturoidClient $fakturoid,
        private FilesystemOperator $invoicesStorage,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        #[Autowire(env: 'int:FAKTUROID_BANK_ACCOUNT_ID')]
        private int $bankAccountId,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->payments = $repositories->get(Payment::class);
        $this->invoices = $repositories->get(Invoice::class);
    }

    public function __invoke(SyncTransfer $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        $row = $this->portal->find($message->sponsorshipId);
        if ($row === null || !$row->isRunningPlan()) {
            return;
        }

        $sponsorId = SponsorId::fromString($row->sponsorId);
        $generatorId = $this->sponsorships->load($id)->fakturoidGeneratorId();
        if ($generatorId === null) {
            $this->createGenerator($id, $sponsorId, $row);
        } else {
            $generator = $this->fakturoid->findGenerator($generatorId);
            if ($generator === null) {
                $this->end($id, $row->isCancelled() ? EndReason::Cancelled : EndReason::NotPaid);

                return;
            }

            $this->issueUpgrades($id, $sponsorId);
        }

        $this->recordInvoices($id, $sponsorId);
        if (!isset($generator)) {
            return;
        }

        // the renewal may have just been recorded
        $row = $this->portal->find($message->sponsorshipId) ?? $row;
        if ($row->hasRunOut($this->clock->now())) {
            $this->fakturoid->deleteGenerator($generator->id);
            $this->end($id, EndReason::Cancelled);

            return;
        }

        if ($generator->isActive === $row->isCancelled()) {
            $this->fakturoid->switchGenerator($generator->id, !$row->isCancelled());
        }

        if (!$row->isCancelled()) {
            $this->updateGenerator($generator, $sponsorId, $row);
        }
    }

    private function end(SponsorshipId $id, EndReason $reason): void
    {
        $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->end($reason));
        $this->bus->dispatch(new SendEndingEmail($id->toString()));
    }

    /** Its first invoice is issued within seconds. */
    private function createGenerator(SponsorshipId $id, SponsorId $sponsorId, PortalSponsorship $row): void
    {
        $now = $this->clock->now();
        $treatment = $this->sponsors->load($sponsorId)->vatTreatment($now);
        $subjectId = $this->saveSubject($sponsorId, $treatment);
        $today = $now->setTimezone(new DateTimeZone('Europe/Prague'))->format('Y-m-d');
        $generator = $this->fakturoid->createGenerator($id, $subjectId, $this->draft($row, $treatment)->generator($id, $subjectId, $this->bankAccountId, $today));
        for ($attempt = 1; $this->fakturoid->transferInvoices($sponsorId, $id) === []; $attempt++) {
            if ($attempt === self::FIRST_INVOICE_ATTEMPTS) {
                throw new FakturoidRequestFailed(sprintf('Generator %d has not issued its first invoice.', $generator->id));
            }

            sleep(2);
        }

        $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->linkFakturoidGenerator($generator->id));
    }

    private function issueUpgrades(SponsorshipId $id, SponsorId $sponsorId): void
    {
        $upgrades = $this->sponsorships->load($id)->uninvoicedUpgrades();
        if ($upgrades === []) {
            return;
        }

        $issued = array_map(static fn (TransferInvoice $invoice) => $invoice->reference, $this->fakturoid->transferInvoices($sponsorId, $id));
        $treatment = $this->sponsors->load($sponsorId)->vatTreatment($this->clock->now());
        $subjectId = $this->saveSubject($sponsorId, $treatment);
        foreach ($upgrades as $reference => $upgrade) {
            if (!in_array($reference, $issued, true)) {
                $this->fakturoid->createInvoice(TransferDraft::upgrade($reference, $upgrade, $treatment, $subjectId, $this->bankAccountId));
            }
        }
    }

    private function recordInvoices(SponsorshipId $id, SponsorId $sponsorId): void
    {
        $invoices = $this->fakturoid->transferInvoices($sponsorId, $id);
        $this->sponsorships->update($id, function (Sponsorship $sponsorship) use ($id, $invoices): void {
            foreach ($invoices as $invoice) {
                $payment = $this->payments->has($invoice->id) ? $this->payments->load($invoice->id) : null;
                $this->payments->save(TransferInvoiceRecorder::record($invoice, $payment, $id, $sponsorship));
                if (!$this->invoices->has($invoice->id)) {
                    $this->invoices->save(Invoice::issue($invoice->id, $invoice->issued, $invoice->vatTreatment, $invoice->tags));
                }
            }

            $sponsorship->transfersChecked(array_any($invoices, static fn (TransferInvoice $invoice) => $invoice->isOverdue));
        });

        foreach ($invoices as $invoice) {
            foreach ($invoice->emails($this->storePdf($invoice), $this->clock->now()) as $email) {
                $this->bus->dispatch($email);
            }
        }
    }

    /** @return string its path */
    private function storePdf(TransferInvoice $invoice): string
    {
        $path = $this->invoices->load($invoice->id)->pdfPath();
        if ($path !== null) {
            return $path;
        }

        $path = $invoice->id->toString() . '.pdf';
        $this->invoicesStorage->write($path, $this->fakturoid->downloadPdf($invoice->issued->id));
        $this->transaction->run(function () use ($invoice, $path): void {
            $stored = $this->invoices->load($invoice->id);
            $stored->pdfStored($path);
            $this->invoices->save($stored);
        });

        return $path;
    }

    /** Fakturoid repeats what we told it, so it has to hear about another tier, and before each invoice about the VAT. */
    private function updateGenerator(FakturoidGenerator $generator, SponsorId $sponsorId, PortalSponsorship $row): void
    {
        $treatment = VatTreatment::fromInvoiceTags($generator->tags);
        if ($row->renewsWithin(Sponsor::VAT_ID_CONFIRMATION_LASTS, $this->clock->now())) {
            $renewsOn = $row->paidUntil ?? $this->clock->now();
            $this->vatIds->handle($sponsorId, $renewsOn);
            $treatment = $this->sponsors->load($sponsorId)->vatTreatment($renewsOn);
            $this->saveSubject($sponsorId, $treatment);
        }

        $draft = $this->draft($row, $treatment);
        if (!$draft->matches($generator)) {
            $this->fakturoid->updateGenerator($generator->id, $draft->update($this->saveSubject($sponsorId, $treatment), $this->bankAccountId, $generator->lineId));
        }
    }

    private function draft(PortalSponsorship $row, VatTreatment $treatment): TransferDraft
    {
        $plan = $row->renewalPlan();

        return new TransferDraft($plan->tier, $row->renewalPrice(), $treatment);
    }

    private function saveSubject(SponsorId $sponsorId, VatTreatment $treatment): int
    {
        $billing = $this->personalData->billingDetails($this->sponsors->load($sponsorId)->detailsId());

        return $this->fakturoid->saveSubject($sponsorId, SubjectDraft::body($sponsorId, $billing, $treatment));
    }
}

<?php declare(strict_types = 1);

namespace App\Email;

use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use League\Flysystem\FilesystemOperator;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler]
final readonly class SendTransferEmailHandler
{
    /** @var Repository<Payment> */
    private Repository $payments;

    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private PersonalDataRepository $personalData,
        private FilesystemOperator $invoicesStorage,
        private EmailClient $emails,
    )
    {
        $this->payments = $repositories->get(Payment::class);
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function __invoke(SendTransferEmail $message): void
    {
        $paymentId = PaymentId::fromString($message->paymentId);
        $payment = $this->payments->load($paymentId)->details();
        $billing = $this->personalData->billingDetails($this->sponsors->load($payment->sponsorId)->detailsId());
        $this->emails->sendOnce(EmailId::ofTransfer($paymentId, $message->notice), fn (): Email => TransferEmail::create(
            $billing,
            $payment,
            $message,
            $this->invoicesStorage->read($message->pdfPath),
        ));
        if ($payment->purpose->startsSponsorship()) {
            // it runs already, and the payment will not be announced again
            $this->emails->sendOnce(EmailId::ofNewSponsorship($payment->sponsorshipId), static fn (): Email => TeamEmail::newSponsorship($billing, $payment, false));
        }
    }
}

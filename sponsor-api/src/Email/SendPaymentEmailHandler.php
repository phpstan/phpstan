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
final readonly class SendPaymentEmailHandler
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

    public function __invoke(SendPaymentEmail $message): void
    {
        $paymentId = PaymentId::fromString($message->paymentId);
        $this->emails->sendOnce(EmailId::ofPayment($paymentId, $message->fakturoidId), function () use ($paymentId, $message): Email {
            $payment = $this->payments->load($paymentId)->details();
            $billing = $this->personalData->billingDetails($this->sponsors->load($payment->sponsorId)->detailsId());

            return PaymentEmail::create($billing, $payment, $message->invoiceNumber, $this->invoicesStorage->read($message->pdfPath));
        });
    }
}

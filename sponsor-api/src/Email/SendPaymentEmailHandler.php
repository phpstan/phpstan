<?php declare(strict_types = 1);

namespace App\Email;

use App\Infrastructure\Database\Transaction;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use League\Flysystem\FilesystemOperator;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendPaymentEmailHandler
{
    /** @var Repository<Payment> */
    private Repository $payments;

    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<SentEmail> */
    private Repository $emails;

    public function __construct(
        RepositoryManager $repositories,
        private Transaction $transaction,
        private PersonalDataRepository $personalData,
        private FilesystemOperator $invoicesStorage,
        // the transport, because the mailer does not return the ID of the message
        private TransportInterface $transport,
    )
    {
        $this->payments = $repositories->get(Payment::class);
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->emails = $repositories->get(SentEmail::class);
    }

    public function __invoke(SendPaymentEmail $message): void
    {
        $paymentId = PaymentId::fromString($message->paymentId);
        $emailId = EmailId::ofPayment($paymentId);
        if ($this->emails->has($emailId)) {
            return;
        }

        $payment = $this->payments->load($paymentId)->details();
        $billing = $this->personalData->billingDetails($this->sponsors->load($payment->sponsorId)->detailsId());
        $email = PaymentEmail::create($billing, $payment, $message->invoiceNumber, $this->invoicesStorage->read($message->pdfPath));
        $sent = $this->transport->send($email);

        $this->transaction->run(function () use ($emailId, $sent): void {
            $this->emails->save(SentEmail::sent($emailId, $sent?->getMessageId() ?? ''));
        });
    }
}

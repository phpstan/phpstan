<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Infrastructure\Database\Transaction;
use App\Payment\Payment;
use App\Sponsorship\Sponsorship;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class StripeInvoiceChangedHandler
{
    /** @var Repository<Payment> */
    private Repository $payments;

    /** @var Repository<Sponsorship> */
    private Repository $sponsorships;

    public function __construct(
        RepositoryManager $repositories,
        private Transaction $transaction,
        private StripeInvoiceClient $stripe,
        private LoggerInterface $logger,
    )
    {
        $this->payments = $repositories->get(Payment::class);
        $this->sponsorships = $repositories->get(Sponsorship::class);
    }

    public function __invoke(StripeInvoiceChanged $message): void
    {
        $invoice = $this->stripe->find($message->invoiceId);
        $this->transaction->run(function () use ($invoice): void {
            // A signup is saved before Stripe hears about it, so this one belongs to another database of the same sandbox
            if (!$this->sponsorships->has($invoice->sponsorshipId)) {
                $this->logger->warning('Stripe invoice {invoice} is for an unknown sponsorship.', ['invoice' => $invoice->id->toString()]);

                return;
            }

            $sponsorship = $this->sponsorships->load($invoice->sponsorshipId);
            $payment = StripeInvoiceRecorder::record(
                $invoice,
                $this->payments->has($invoice->id) ? $this->payments->load($invoice->id) : null,
                $sponsorship,
                $sponsorship->sponsorId(),
            );
            $this->payments->save($payment);
            $this->sponsorships->save($sponsorship);
        });
    }
}

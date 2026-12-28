<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Email\SendEndingEmail;
use App\Invoicing\IssueCreditNote;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Sponsorship\EndReason;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipRepository;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/** Each step may be repeated. */
#[AsMessageHandler]
final readonly class StripeMoneyReturnedHandler
{
    /** @var Repository<Payment> */
    private Repository $payments;

    public function __construct(
        RepositoryManager $repositories,
        private SponsorshipRepository $sponsorships,
        private StripeInvoiceClient $stripe,
        private StripeInvoiceChangedHandler $invoiceChanged,
        private StripeCancellationClient $cancellations,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    )
    {
        $this->payments = $repositories->get(Payment::class);
    }

    public function __invoke(StripeMoneyReturned $message): void
    {
        $invoiceId = $this->stripe->findOurs($message->paymentIntentId);
        if ($invoiceId === null) {
            return;
        }

        // this may be faster than the webhook about the payment
        ($this->invoiceChanged)(new StripeInvoiceChanged($invoiceId));
        $paymentId = PaymentId::fromString($invoiceId);
        if (!$this->payments->has($paymentId) || !$this->payments->load($paymentId)->isSucceeded()) {
            // it belongs to another database, or the refund waits for the debit to arrive, and Stripe reports it again then
            return;
        }

        $refunds = $this->stripe->refunds($message->paymentIntentId);
        $disputes = $this->stripe->disputes($message->paymentIntentId);
        $sponsorshipId = $this->payments->load($paymentId)->details()->sponsorshipId;
        $now = $this->clock->now();
        $failed = [];
        $this->sponsorships->update($sponsorshipId, function (Sponsorship $sponsorship) use ($paymentId, $refunds, $disputes, $now, &$failed): void {
            $payment = $this->payments->load($paymentId);
            $failed = StripeReturnRecorder::record($refunds, $disputes, $payment, $sponsorship, $now);
            $this->payments->save($payment);
        });
        foreach ($failed as $refundId) {
            $this->logger->error('Refund {refund} of invoice {invoice} did not reach the sponsor. Return the money in another way.', ['refund' => $refundId, 'invoice' => $invoiceId]);
        }

        foreach (array_keys($this->payments->load($paymentId)->returned()) as $reversalId) {
            $this->bus->dispatch(new IssueCreditNote($invoiceId, $reversalId));
        }

        foreach (StripeReturnRecorder::toAnswer($disputes, $invoiceId, $message->paymentIntentId) as $email) {
            $this->bus->dispatch($email);
        }

        $sponsorship = $this->sponsorships->load($sponsorshipId);
        if ($sponsorship->ending()?->reason === EndReason::DisputeLost) {
            $this->cancellations->stopRenewal($sponsorship->stripeSubscriptionId());
            $this->cancellations->end($sponsorship->stripeSubscriptionId());
            $this->bus->dispatch(new SendEndingEmail($sponsorshipId->toString()));
        }
    }
}

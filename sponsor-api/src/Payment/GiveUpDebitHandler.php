<?php declare(strict_types = 1);

namespace App\Payment;

use App\Email\SendPaymentFailedEmail;
use App\Sponsorship\SponsorshipRepository;
use App\Stripe\StripeCancellationClient;
use App\Stripe\StripeChangeClient;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeInvoiceChangedHandler;
use App\Stripe\StripeInvoiceClient;
use LogicException;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/** The sponsorship does not start, or keeps its plan. Each step may be repeated. */
#[AsMessageHandler]
final readonly class GiveUpDebitHandler
{
    /** @var Repository<Payment> */
    private Repository $payments;

    public function __construct(
        RepositoryManager $repositories,
        private SponsorshipRepository $sponsorships,
        private StripeCancellationClient $cancellations,
        private StripeChangeClient $changes,
        private StripeInvoiceClient $invoices,
        private StripeInvoiceChangedHandler $invoiceChanged,
        private MessageBusInterface $bus,
    )
    {
        $this->payments = $repositories->get(Payment::class);
    }

    public function __invoke(GiveUpDebit $message): void
    {
        $payment = $this->payments->load(PaymentId::fromString($message->paymentId))->details();
        $sponsorship = $this->sponsorships->load($payment->sponsorshipId);
        if ($payment->purpose === PaymentPurpose::Change) {
            // Stripe has changed the plan without waiting for the debit
            $this->changes->undoUpgrade($sponsorship->stripeSubscriptionId(), $sponsorship->plan() ?? throw new LogicException('A one-time sponsorship cannot change.'));
        } else {
            $this->cancellations->end($sponsorship->stripeSubscriptionId());
        }

        $this->invoices->void($message->paymentId);
        ($this->invoiceChanged)(new StripeInvoiceChanged($message->paymentId));
        $this->bus->dispatch(new SendPaymentFailedEmail($message->paymentId, $message->debitId));
    }
}

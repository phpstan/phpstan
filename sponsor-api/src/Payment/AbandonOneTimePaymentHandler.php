<?php declare(strict_types = 1);

namespace App\Payment;

use App\Sponsor\Sponsor;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRepository;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeInvoiceChangedHandler;
use App\Stripe\StripeInvoiceClient;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class AbandonOneTimePaymentHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private SponsorshipRepository $sponsorships,
        private StripeInvoiceClient $stripe,
        private StripeInvoiceChangedHandler $invoiceChanged,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function __invoke(AbandonOneTimePayment $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        $customerId = $this->sponsors->load($this->sponsorships->load($id)->sponsorId())->stripeCustomerId();
        $invoiceId = $customerId === null ? null : $this->stripe->voidOneTime($customerId, $id);
        if ($invoiceId !== null) {
            // when it was paid after all, this records it
            ($this->invoiceChanged)(new StripeInvoiceChanged($invoiceId));

            return;
        }

        $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->firstPaymentAbandoned());
    }
}

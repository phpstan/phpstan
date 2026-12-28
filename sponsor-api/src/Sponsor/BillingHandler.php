<?php declare(strict_types = 1);

namespace App\Sponsor;

use App\Infrastructure\Database\Transaction;
use App\Sponsorship\ChangeHandler;
use App\Sponsorship\Collection;
use App\Sponsorship\PortalSponsorship;
use App\Sponsorship\PortalSponsorshipRepository;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRepository;
use App\Stripe\StripeSignupClient;
use App\Vat\Price;
use App\Vat\VatIdCheckHandler;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/** Changes the billing details. Invoices that were already issued, proforma ones too, stay as they are. */
final readonly class BillingHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private PersonalDataRepository $personalData,
        private PortalSponsorshipRepository $portal,
        private SponsorshipRepository $sponsorships,
        private ChangeHandler $changes,
        private Transaction $transaction,
        private VatIdCheckHandler $vatIds,
        private StripeSignupClient $stripe,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    /** @return ?Price of the next payment, null when the sponsorship does not renew */
    public function save(SponsorId $sponsorId, BillingDetails $billing): ?Price
    {
        $running = array_find($this->portal->findBySponsor($sponsorId), static fn (PortalSponsorship $sponsorship) => $sponsorship->isRunningPlan());
        $current = $this->personalData->billingDetails($this->sponsors->load($sponsorId)->detailsId());
        if ($running?->collection === Collection::Stripe && !$billing->isTaxedLike($current)) {
            $this->assertNothingToPay(SponsorshipId::fromString($running->id));
        }

        $detailsId = PersonalDataId::generate();
        $this->transaction->run(function () use ($sponsorId, $billing, $detailsId): void {
            $sponsor = $this->sponsors->load($sponsorId);
            $current = $this->personalData->billingDetails($sponsor->detailsId());
            if ($current->email !== $billing->email) {
                throw new SponsorRefused('A new address has to be confirmed first.');
            }

            if (!$current->equals($billing)) {
                $this->personalData->addBillingDetails($detailsId, $sponsorId, $billing);
                $sponsor->changeBillingDetails($detailsId, $billing->country);
                $this->sponsors->save($sponsor);
            }
        });

        $now = $this->clock->now();
        $this->vatIds->handle($sponsorId, $now);
        $sponsor = $this->sponsors->load($sponsorId);
        $customerId = $sponsor->stripeCustomerId();
        if ($customerId !== null) {
            $this->stripe->updateCustomer($customerId, $billing);
        }

        if ($running === null || $running->isCancelled()) {
            return null;
        }

        if ($running->collection === Collection::BankTransfer) {
            // the next proforma invoice may be issued any day now
            $this->bus->dispatch($running->transferSync());
        }

        return Price::of($running->renewalPlan()->price, $sponsor->vatTreatment($now));
    }

    /** Stripe has already put the VAT on an invoice that waits for its payment, and ours has to say the same. */
    private function assertNothingToPay(SponsorshipId $id): void
    {
        $this->changes->stopUnpaidUpgrade($id);
        if ($this->sponsorships->load($id)->isPaymentDue($this->clock->now())) {
            throw new SponsorRefused('The country and the VAT ID cannot change while a payment is due.');
        }
    }
}

<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Email\SendScheduledChangeEmail;
use App\Invoicing\SyncTransfer;
use App\Payment\PaymentMethodType;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Stripe\StripeChangeClient;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeInvoiceChangedHandler;
use App\Stripe\StripeRenewalClient;
use App\Vat\Price;
use App\Vat\VatIdCheckHandler;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/** Changes the tier or the frequency of the running sponsorship. */
final readonly class ChangeHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private SponsorshipRepository $sponsorships,
        private VatIdCheckHandler $vatIds,
        private StripeChangeClient $stripe,
        private StripeRenewalClient $renewals,
        private StripeInvoiceChangedHandler $invoiceChanged,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function prices(SponsorId $sponsorId, Plan $new): ChangePricesResponse
    {
        $now = $this->clock->now();
        $sponsorship = $this->sponsorships->load($this->sponsorships->findRunning($sponsorId));
        // only asks whether it is possible, because nothing is saved
        $sponsorship->change($new, $now, $this->isPaidByDebit($sponsorId));
        $this->vatIds->handle($sponsorId, $now);
        $renewal = Price::of($new->price, $this->sponsors->load($sponsorId)->vatTreatment($now));
        $transfer = array_find($sponsorship->uninvoicedUpgrades(), static fn (TransferUpgrade $upgrade) => $upgrade->plan->equals($new));
        if ($transfer !== null) {
            return new ChangePricesResponse($transfer->price($this->sponsors->load($sponsorId)->vatTreatment($now)), $renewal);
        }

        if ($sponsorship->requestedPlan() === null) {
            return new ChangePricesResponse(null, $renewal);
        }

        $subscriptionId = $sponsorship->stripeSubscriptionId();

        return new ChangePricesResponse($this->stripe->upgradePrice($subscriptionId, $new, $this->upgradeVat($sponsorId, $subscriptionId, $now), $now), $renewal);
    }

    /**
     * @param ?int $expectedTotal euro cents with VAT that the sponsor agreed to pay now
     * @return ?string the client secret when the bank wants a confirmation or refused the card, null when the sponsor has nothing more to do
     */
    public function change(SponsorId $sponsorId, Plan $new, ?int $expectedTotal): ?string
    {
        $id = $this->sponsorships->findRunning($sponsorId);
        $this->stopUnpaidUpgrade($id);
        $upgrade = $this->prices($sponsorId, $new)->now;
        if ($upgrade?->price->total !== $expectedTotal) {
            throw new PriceChanged('The price of the change is different now.');
        }

        $now = $this->clock->now();
        $sponsorship = $this->sponsorships->load($id);
        if ($sponsorship->isPaidByTransfer()) {
            $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->change($new, $now));
            $this->bus->dispatch(new SyncTransfer($id->toString()));
            $this->bus->dispatch(new SendScheduledChangeEmail($id->toString()));

            return null;
        }

        $subscriptionId = $sponsorship->stripeSubscriptionId();
        $byDebit = $this->isPaidByDebit($sponsorId);
        if ($upgrade === null) {
            $this->stripe->schedule($subscriptionId, $new);
            $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->change($new, $now, $byDebit));
            $this->bus->dispatch(new SendScheduledChangeEmail($id->toString()));

            return null;
        }

        // the webhook may be faster than the answer to our call
        $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->change($new, $now, $byDebit));
        [$invoiceId, $clientSecret] = $this->stripe->upgrade($subscriptionId, $new, $this->upgradeVat($sponsorId, $subscriptionId, $now), $now, $byDebit);
        // the portal shows the result without waiting for the webhook
        ($this->invoiceChanged)(new StripeInvoiceChanged($invoiceId));

        $sponsorship = $this->sponsorships->load($id);

        return $sponsorship->requestedPlan() === null || $sponsorship->isDebitSent() ? null : $clientSecret;
    }

    public function dropScheduled(SponsorId $sponsorId): void
    {
        $id = $this->sponsorships->findRunning($sponsorId);
        $now = $this->clock->now();
        $sponsorship = $this->sponsorships->load($id);
        $sponsorship->dropScheduledChange($now);
        if (!$sponsorship->isPaidByTransfer()) {
            $this->stripe->unschedule($sponsorship->stripeSubscriptionId());
        }

        $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->dropScheduledChange($now));
        if ($sponsorship->isPaidByTransfer()) {
            $this->bus->dispatch(new SyncTransfer($id->toString()));
        }
    }

    private function isPaidByDebit(SponsorId $sponsorId): bool
    {
        return $this->sponsors->load($sponsorId)->paymentMethod()?->type === PaymentMethodType::SepaDebit;
    }

    private function upgradeVat(SponsorId $sponsorId, string $subscriptionId, DateTimeImmutable $now): VatTreatment
    {
        return $this->sponsors->load($sponsorId)->vatTreatment($now)->afterPayingAs($this->renewals->chargedVat($subscriptionId));
    }

    /** Somebody who left the payment of an upgrade unfinished may choose again. So may somebody whose request to Stripe failed. */
    public function stopUnpaidUpgrade(SponsorshipId $id): void
    {
        $sponsorship = $this->sponsorships->load($id);
        // a debit cannot be stopped
        if ($sponsorship->requestedPlan() === null || $sponsorship->isDebitSent()) {
            return;
        }

        if ($this->isPaidByDebit($sponsorship->sponsorId()) && $sponsorship->plan() !== null) {
            // Stripe may have changed the plan before the debit could be sent
            $this->stripe->undoUpgrade($sponsorship->stripeSubscriptionId(), $sponsorship->plan());
        }

        $invoiceId = $this->stripe->stopUpgrade($sponsorship->stripeSubscriptionId());
        if ($invoiceId !== null) {
            ($this->invoiceChanged)(new StripeInvoiceChanged($invoiceId));
        }
    }
}

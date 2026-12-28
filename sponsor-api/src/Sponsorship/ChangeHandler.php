<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Infrastructure\Database\Transaction;
use App\Invoicing\SyncTransfer;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Stripe\StripeChangeClient;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeInvoiceChangedHandler;
use App\Stripe\StripeRenewalClient;
use App\Vat\Price;
use App\Vat\VatIdCheckHandler;
use App\Vat\VatTreatment;
use Closure;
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

    /** @var Repository<Sponsorship> */
    private Repository $sponsorships;

    public function __construct(
        RepositoryManager $repositories,
        private PortalSponsorshipRepository $portal,
        private Transaction $transaction,
        private VatIdCheckHandler $vatIds,
        private StripeChangeClient $stripe,
        private StripeRenewalClient $renewals,
        private StripeInvoiceChangedHandler $invoiceChanged,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->sponsorships = $repositories->get(Sponsorship::class);
    }

    /** @return array{?UpgradePrice, Price} what is paid now, null when the change waits for the renewal, and what each renewal costs */
    public function prices(SponsorId $sponsorId, Plan $new): array
    {
        $now = $this->clock->now();
        $sponsorship = $this->sponsorships->load($this->find($sponsorId));
        // only asks whether it is possible, because nothing is saved
        $sponsorship->change($new, $now);
        $this->vatIds->handle($sponsorId, $now);
        $renewal = Price::of($new->price(), $this->sponsors->load($sponsorId)->vatTreatment($now));
        $transfer = array_find($sponsorship->uninvoicedUpgrades(), static fn (TransferUpgrade $upgrade) => $upgrade->plan->equals($new));
        if ($transfer !== null) {
            return [$transfer->price($this->sponsors->load($sponsorId)->vatTreatment($now)), $renewal];
        }

        if ($sponsorship->requestedPlan() === null) {
            return [null, $renewal];
        }

        $subscriptionId = $sponsorship->stripeSubscriptionId();

        return [$this->stripe->upgradePrice($subscriptionId, $new, $this->upgradeVat($sponsorId, $subscriptionId, $now), $now), $renewal];
    }

    /**
     * @param ?int $expectedTotal euro cents with VAT that the sponsor agreed to pay now
     * @return ?string the client secret when the bank wants a confirmation or refused the card, null when all is done
     */
    public function change(SponsorId $sponsorId, Plan $new, ?int $expectedTotal): ?string
    {
        $id = $this->find($sponsorId);
        $this->finishPrevious($id);
        [$upgrade] = $this->prices($sponsorId, $new);
        if ($upgrade?->price->total !== $expectedTotal) {
            throw new PriceChanged('The price of the change is different now.');
        }

        $now = $this->clock->now();
        $sponsorship = $this->sponsorships->load($id);
        if ($sponsorship->isPaidByTransfer()) {
            $this->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->change($new, $now));
            $this->bus->dispatch(new SyncTransfer($id->toString()));

            return null;
        }

        $subscriptionId = $sponsorship->stripeSubscriptionId();
        if ($upgrade === null) {
            $this->stripe->schedule($subscriptionId, $new);
            $this->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->change($new, $now));

            return null;
        }

        // the webhook may be faster than the answer to our call
        $this->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->change($new, $now));
        [$invoiceId, $clientSecret] = $this->stripe->upgrade($subscriptionId, $new, $this->upgradeVat($sponsorId, $subscriptionId, $now), $now);
        // the portal shows the result without waiting for the webhook
        ($this->invoiceChanged)(new StripeInvoiceChanged($invoiceId));

        return $this->sponsorships->load($id)->requestedPlan() === null ? null : $clientSecret;
    }

    public function dropScheduled(SponsorId $sponsorId): void
    {
        $id = $this->find($sponsorId);
        $now = $this->clock->now();
        $sponsorship = $this->sponsorships->load($id);
        $sponsorship->dropScheduledChange($now);
        if (!$sponsorship->isPaidByTransfer()) {
            $this->stripe->unschedule($sponsorship->stripeSubscriptionId());
        }

        $this->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->dropScheduledChange($now));
        if ($sponsorship->isPaidByTransfer()) {
            $this->bus->dispatch(new SyncTransfer($id->toString()));
        }
    }

    private function upgradeVat(SponsorId $sponsorId, string $subscriptionId, DateTimeImmutable $now): VatTreatment
    {
        return $this->sponsors->load($sponsorId)->vatTreatment($now)->afterPayingAs($this->renewals->chargedVat($subscriptionId));
    }

    /** Somebody who left the payment of an upgrade unfinished may choose again. So may somebody whose request to Stripe failed. */
    private function finishPrevious(SponsorshipId $id): void
    {
        $sponsorship = $this->sponsorships->load($id);
        if ($sponsorship->requestedPlan() === null) {
            return;
        }

        $invoiceId = $this->stripe->stopUpgrade($sponsorship->stripeSubscriptionId());
        if ($invoiceId !== null) {
            ($this->invoiceChanged)(new StripeInvoiceChanged($invoiceId));
        }
    }

    private function find(SponsorId $sponsorId): SponsorshipId
    {
        $running = array_find($this->portal->findBySponsor($sponsorId), static fn (PortalSponsorship $sponsorship) => $sponsorship->isRunningPlan())
            ?? throw new SponsorshipRefused('There is no running sponsorship.');

        return SponsorshipId::fromString($running->id);
    }

    /** @param Closure(Sponsorship): void $change */
    private function update(SponsorshipId $id, Closure $change): void
    {
        $this->transaction->run(function () use ($id, $change): void {
            $sponsorship = $this->sponsorships->load($id);
            $change($sponsorship);
            $this->sponsorships->save($sponsorship);
        });
    }
}

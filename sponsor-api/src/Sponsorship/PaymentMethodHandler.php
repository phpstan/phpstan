<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Email\SendPaymentMethodEmail;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeInvoiceChangedHandler;
use App\Stripe\StripePaymentMethodClient;
use App\Stripe\StripeSubscriptionChanged;
use App\Stripe\StripeSubscriptionChangedHandler;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Stripe\Invoice;
use Symfony\Component\Messenger\MessageBusInterface;

/** Replaces the card or the IBAN of the running sponsorship, and pays for an overdue renewal with it. */
final readonly class PaymentMethodHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private SponsorshipRepository $sponsorships,
        private PortalSponsorshipRepository $portal,
        private PersonalDataRepository $personalData,
        private StripePaymentMethodClient $stripe,
        private StripeInvoiceChangedHandler $invoiceChanged,
        private StripeSubscriptionChangedHandler $subscriptionChanged,
        private MessageBusInterface $bus,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function start(SponsorId $sponsorId): PaymentMethodFormResponse
    {
        $id = $this->sponsorships->findRunning($sponsorId);
        $subscriptionId = $this->subscriptionId($id);
        $plan = $this->portal->find($id->toString())?->renewalPlan();
        $country = $this->personalData->billingDetails($this->sponsors->load($sponsorId)->detailsId())->country;

        return new PaymentMethodFormResponse(
            $this->stripe->createSetup($subscriptionId, $id, $plan !== null && SepaDebit::isAvailable($plan, $country)),
            $this->dueRenewal($id, $subscriptionId)?->amount_remaining,
        );
    }

    /** @return ?string the client secret when the bank wants a confirmation of the overdue payment or refused it, null when the sponsor has nothing more to do */
    public function useSaved(SponsorId $sponsorId): ?string
    {
        $id = $this->sponsorships->findRunning($sponsorId);
        $subscriptionId = $this->subscriptionId($id);
        $methodId = $this->stripe->findSaved($subscriptionId, $id) ?? throw new SponsorshipRefused('No payment method was saved.');
        $this->stripe->useFor($subscriptionId, $methodId, $this->sponsorships->load($id)->isDebitSent());
        // the portal shows the result without waiting for the webhooks
        ($this->subscriptionChanged)(new StripeSubscriptionChanged($subscriptionId, $id->toString()));

        $due = $this->dueRenewal($id, $subscriptionId);
        if ($due === null) {
            $this->bus->dispatch(new SendPaymentMethodEmail($sponsorId->toString()));

            return null;
        }

        $clientSecret = $this->stripe->pay($due->id, $methodId);
        ($this->invoiceChanged)(new StripeInvoiceChanged($due->id));

        return $clientSecret;
    }

    private function dueRenewal(SponsorshipId $id, string $subscriptionId): ?Invoice
    {
        // nothing else can pay for it once a debit is on its way
        return $this->sponsorships->load($id)->isDebitSent() ? null : $this->stripe->dueRenewal($subscriptionId);
    }

    private function subscriptionId(SponsorshipId $id): string
    {
        $sponsorship = $this->sponsorships->load($id);
        if ($sponsorship->isPaidByTransfer()) {
            throw new SponsorshipRefused('The sponsorship is paid by bank transfer.');
        }

        return $sponsorship->stripeSubscriptionId();
    }
}

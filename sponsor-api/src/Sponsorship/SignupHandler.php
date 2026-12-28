<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Infrastructure\Database\Transaction;
use App\Invoicing\SyncTransfer;
use App\Payment\PaymentMethodType;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Sponsor\SponsorRefused;
use App\Stripe\StripeSignupClient;
use App\Vat\Price;
use App\Vat\VatId;
use App\Vat\VatTreatment;
use App\Vat\ViesAnswer;
use App\Vat\ViesClient;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class SignupHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<Sponsorship> */
    private Repository $sponsorships;

    public function __construct(
        RepositoryManager $repositories,
        private PersonalDataRepository $personalData,
        private PortalSponsorshipRepository $portal,
        private Transaction $transaction,
        private ViesClient $vies,
        private StripeSignupClient $stripe,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->sponsorships = $repositories->get(Sponsorship::class);
    }

    /** @return ?string the client secret with which the browser confirms the payment, null for a bank transfer */
    public function handle(SponsorId $sponsorId, Signup $signup): ?string
    {
        if ($signup->plan !== null && $this->portal->hasRunningPlan($sponsorId)) {
            throw new SponsorshipRefused('The sponsor already has a running sponsorship.');
        }

        if (!$signup->isMethodAvailable()) {
            throw new SponsorshipRefused('This method cannot pay for this sponsorship.');
        }

        $billing = $signup->billing;
        $vies = $billing->vatId !== null && VatTreatment::needsVies($billing->country, $billing->vatId)
            ? $this->vies->check(VatId::fromInput($billing->country, $billing->vatId))
            : null;
        $checkedAt = $this->clock->now();
        $treatment = VatTreatment::decide($billing->country, $vies?->answer);
        $net = $signup->netAmount();
        if (Price::of($net, $treatment)->total !== $signup->expectedTotal) {
            throw new PriceChanged('The price with VAT has changed.');
        }

        $sponsorshipId = SponsorshipId::generate();
        $detailsId = PersonalDataId::generate();
        $this->transaction->run(function () use ($signup, $vies, $checkedAt, $net, $sponsorId, $sponsorshipId, $detailsId): void {
            $sponsor = $this->sponsors->load($sponsorId);
            $current = $this->personalData->billingDetails($sponsor->detailsId());
            if ($current->email !== $signup->billing->email) {
                throw new SponsorRefused('A new address has to be confirmed first.');
            }

            if (!$current->equals($signup->billing)) {
                $this->personalData->addBillingDetails($detailsId, $sponsorId, $signup->billing);
                $sponsor->changeBillingDetails($detailsId, $signup->billing->country);
            }

            if ($vies !== null && $vies->answer !== ViesAnswer::Unavailable) {
                $sponsor->vatIdChecked($sponsor->detailsId(), $vies->answer === ViesAnswer::Registered, $checkedAt, $vies->consultationNumber);
            }

            $this->sponsors->save($sponsor);
            $this->sponsorships->save(
                match (true) {
                    $signup->plan === null => Sponsorship::startOneTime($sponsorshipId, $sponsorId, $net),
                    $signup->method === PaymentMethodType::BankTransfer => Sponsorship::startByTransfer($sponsorshipId, $sponsorId, $signup->plan, $signup->billing->country, $checkedAt),
                    default => Sponsorship::start($sponsorshipId, $sponsorId, $signup->plan),
                },
            );
        });

        if ($signup->method === PaymentMethodType::BankTransfer) {
            $this->bus->dispatch(new SyncTransfer($sponsorshipId->toString()));

            return null;
        }

        $customerId = $this->stripeCustomer($sponsorId, $billing);
        if ($signup->plan === null) {
            return $this->stripe->createInvoice($sponsorshipId, $customerId, $net, $treatment);
        }

        [$subscriptionId, $clientSecret] = $this->stripe->createSubscription(
            $sponsorshipId,
            $customerId,
            $signup->plan,
            $treatment,
            $signup->method === PaymentMethodType::SepaDebit,
        );
        $this->transaction->run(function () use ($sponsorshipId, $subscriptionId): void {
            $sponsorship = $this->sponsorships->load($sponsorshipId);
            $sponsorship->linkStripeSubscription($subscriptionId);
            $this->sponsorships->save($sponsorship);
        });

        return $clientSecret;
    }

    private function stripeCustomer(SponsorId $sponsorId, BillingDetails $billing): string
    {
        $customerId = $this->sponsors->load($sponsorId)->stripeCustomerId();
        if ($customerId !== null) {
            $this->stripe->updateCustomer($customerId, $billing);

            return $customerId;
        }

        $customerId = $this->stripe->createCustomer($sponsorId, $billing);
        $this->transaction->run(function () use ($sponsorId, $customerId): void {
            $sponsor = $this->sponsors->load($sponsorId);
            $sponsor->linkStripeCustomer($customerId);
            $this->sponsors->save($sponsor);
        });

        return $customerId;
    }
}

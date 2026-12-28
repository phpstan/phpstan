<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\PersonalDataId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Stripe\StripeSignupClient;
use App\Vat\Price;
use App\Vat\VatId;
use App\Vat\VatTreatment;
use App\Vat\ViesAnswer;
use App\Vat\ViesClient;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;

final readonly class SignupHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<Sponsorship> */
    private Repository $sponsorships;

    public function __construct(
        RepositoryManager $repositories,
        private PersonalDataRepository $personalData,
        private Transaction $transaction,
        private ViesClient $vies,
        private StripeSignupClient $stripe,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->sponsorships = $repositories->get(Sponsorship::class);
    }

    /** @return string the client secret with which the browser confirms the payment */
    public function handle(Signup $signup): string
    {
        $billing = $signup->billing;
        $vies = $billing->vatId !== null && VatTreatment::needsVies($billing->country, $billing->vatId)
            ? $this->vies->check(VatId::fromInput($billing->country, $billing->vatId))
            : null;
        $checkedAt = $this->clock->now();
        $treatment = VatTreatment::decide($billing->country, $vies?->answer);
        $net = $signup->netAmount();
        if (Price::of($net, $treatment)->total !== $signup->expectedTotal) {
            throw new SignupPriceChanged('The price with VAT has changed.');
        }

        $sponsorId = SponsorId::generate();
        $sponsorshipId = SponsorshipId::generate();
        $detailsId = PersonalDataId::generate();
        $this->transaction->run(function () use ($signup, $vies, $checkedAt, $net, $sponsorId, $sponsorshipId, $detailsId): void {
            $this->personalData->addBillingDetails($detailsId, $sponsorId, $signup->billing);
            $sponsor = Sponsor::register($sponsorId, $detailsId, $signup->billing->country);
            if ($vies !== null && $vies->answer !== ViesAnswer::Unavailable) {
                $sponsor->vatIdChecked($detailsId, $vies->answer === ViesAnswer::Registered, $checkedAt, $vies->consultationNumber);
            }

            $this->sponsors->save($sponsor);
            $this->sponsorships->save(
                $signup->plan !== null
                    ? Sponsorship::start($sponsorshipId, $sponsorId, $signup->plan)
                    : Sponsorship::startOneTime($sponsorshipId, $sponsorId, $net),
            );
        });

        $customerId = $this->stripe->createCustomer($sponsorId, $billing);
        $this->transaction->run(function () use ($sponsorId, $customerId): void {
            $sponsor = $this->sponsors->load($sponsorId);
            $sponsor->linkStripeCustomer($customerId);
            $this->sponsors->save($sponsor);
        });

        if ($signup->plan === null) {
            return $this->stripe->createInvoice($sponsorshipId, $customerId, $net, $treatment);
        }

        [$subscriptionId, $clientSecret] = $this->stripe->createSubscription($sponsorshipId, $customerId, $signup->plan, $treatment);
        $this->transaction->run(function () use ($sponsorshipId, $subscriptionId): void {
            $sponsorship = $this->sponsorships->load($sponsorshipId);
            $sponsorship->linkStripeSubscription($subscriptionId);
            $this->sponsorships->save($sponsorship);
        });

        return $clientSecret;
    }
}

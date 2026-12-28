<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Email\EmailClient;
use App\Email\EmailId;
use App\Email\RenewalEmail;
use App\Email\VatNoticeEmail;
use App\Invoicing\FakturoidClient;
use App\Sponsor\PaymentMethod;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Stripe\StripeRenewalClient;
use App\Stripe\StripeSubscriptionChanged;
use App\Stripe\StripeSubscriptionChangedHandler;
use App\Vat\Price;
use App\Vat\VatIdCheckHandler;
use App\Vat\VatNotice;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CheckRenewalHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private SponsorshipRepository $sponsorships,
        private PortalSponsorshipRepository $portal,
        private PersonalDataRepository $personalData,
        private VatIdCheckHandler $vatIds,
        private StripeRenewalClient $stripe,
        private StripeSubscriptionChangedHandler $subscriptionChanged,
        private FakturoidClient $fakturoid,
        private EmailClient $emails,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function __invoke(CheckRenewal $message): void
    {
        $row = $this->portal->find($message->sponsorshipId);
        if ($row?->paidUntil === null) {
            return;
        }

        $id = SponsorshipId::fromString($message->sponsorshipId);
        $renewsOn = $row->paidUntil;
        $sponsorId = SponsorId::fromString($row->sponsorId);
        $answer = $this->vatIds->handle($sponsorId, $renewsOn);
        $sponsor = $this->sponsors->load($sponsorId);
        $next = $sponsor->vatTreatment($renewsOn);
        $price = Price::of($row->renewalPlan()->price, $next);
        $sponsorship = $this->sponsorships->load($id);
        $charged = $next;
        if ($answer !== null) {
            $charged = $this->chargedVat($sponsorship, $sponsorId, $id) ?? $next;
            if (VatNotice::isDue($charged, $next, $answer, $renewsOn, $this->clock->now())) {
                $this->emails->sendOnce(EmailId::ofVatNotice($id, $renewsOn), fn () => VatNoticeEmail::create(
                    $this->personalData->billingDetails($sponsor->detailsId()),
                    $price,
                    $renewsOn,
                    $answer,
                ));
            }
        }

        if ($sponsorship->isPaidByTransfer()) {
            // the proforma invoice announces the payment
            return;
        }

        $addsVat = $next->rate() > $charged->rate();
        $notice = RenewalNotice::of($row->renewalPlan(), $sponsor->paymentMethod(), $addsVat, $renewsOn);
        if ($notice === RenewalNotice::CardExpires) {
            // the bank may have replaced the card, and Stripe tells us only with the next change of the subscription
            ($this->subscriptionChanged)(new StripeSubscriptionChanged($sponsorship->stripeSubscriptionId(), $message->sponsorshipId));
            $sponsor = $this->sponsors->load($sponsorId);
            $notice = RenewalNotice::of($row->renewalPlan(), $sponsor->paymentMethod(), $addsVat, $renewsOn);
        }

        $method = $sponsor->paymentMethod();
        if ($notice !== null && $method !== null) {
            $this->announce($id, $notice, $sponsor, $row->renewalPlan(), $price, $method, $renewsOn);
        }
    }

    private function announce(SponsorshipId $id, RenewalNotice $notice, Sponsor $sponsor, Plan $plan, Price $price, PaymentMethod $method, DateTimeImmutable $renewsOn): void
    {
        $this->emails->sendOnce(EmailId::ofRenewalNotice($id, $renewsOn), fn () => RenewalEmail::create(
            $this->personalData->billingDetails($sponsor->detailsId()),
            $notice,
            $plan,
            $price,
            $method,
            $renewsOn,
        ));
    }

    private function chargedVat(Sponsorship $sponsorship, SponsorId $sponsorId, SponsorshipId $id): ?VatTreatment
    {
        return $sponsorship->isPaidByTransfer()
            ? array_last($this->fakturoid->transferInvoices($sponsorId, $id))?->vatTreatment
            : $this->stripe->chargedVat($sponsorship->stripeSubscriptionId());
    }
}

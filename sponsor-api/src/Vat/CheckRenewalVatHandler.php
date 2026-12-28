<?php declare(strict_types = 1);

namespace App\Vat;

use App\Email\EmailClient;
use App\Email\EmailId;
use App\Email\VatNoticeEmail;
use App\Invoicing\FakturoidClient;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Sponsorship\PortalSponsorshipRepository;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Stripe\StripeRenewalClient;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CheckRenewalVatHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<Sponsorship> */
    private Repository $sponsorships;

    public function __construct(
        RepositoryManager $repositories,
        private PortalSponsorshipRepository $portal,
        private PersonalDataRepository $personalData,
        private VatIdCheckHandler $vatIds,
        private StripeRenewalClient $stripe,
        private FakturoidClient $fakturoid,
        private EmailClient $emails,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->sponsorships = $repositories->get(Sponsorship::class);
    }

    public function __invoke(CheckRenewalVat $message): void
    {
        $row = $this->portal->find($message->sponsorshipId);
        if ($row?->paidUntil === null) {
            return;
        }

        $renewsOn = $row->paidUntil;
        $sponsorId = SponsorId::fromString($row->sponsorId);
        $answer = $this->vatIds->handle($sponsorId, $renewsOn);
        if ($answer === null) {
            return;
        }

        $id = SponsorshipId::fromString($message->sponsorshipId);
        $sponsor = $this->sponsors->load($sponsorId);
        $next = $sponsor->vatTreatment($renewsOn);
        $sponsorship = $this->sponsorships->load($id);
        $charged = $sponsorship->isPaidByTransfer()
            ? array_last($this->fakturoid->transferInvoices($sponsorId, $id))?->vatTreatment
            : $this->stripe->chargedVat($sponsorship->stripeSubscriptionId());
        if ($charged === null) {
            return;
        }

        if (VatNotice::isDue($charged, $next, $answer, $renewsOn, $this->clock->now())) {
            $this->emails->sendOnce(EmailId::ofVatNotice($id, $renewsOn), fn () => VatNoticeEmail::create(
                $this->personalData->billingDetails($sponsor->detailsId()),
                Price::of($row->renewalPlan()->price, $next),
                $renewsOn,
                $answer,
            ));
        }
    }
}

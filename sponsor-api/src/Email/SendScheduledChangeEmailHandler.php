<?php declare(strict_types = 1);

namespace App\Email;

use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRepository;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendScheduledChangeEmailHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private SponsorshipRepository $sponsorships,
        private PersonalDataRepository $personalData,
        private EmailClient $emails,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function __invoke(SendScheduledChangeEmail $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        $sponsorship = $this->sponsorships->load($id);
        $change = $sponsorship->scheduledChange();
        if ($change === null) {
            return;
        }

        $sponsor = $this->sponsors->load($sponsorship->sponsorId());
        $this->emails->sendOnce(EmailId::ofScheduledChange($id, $change), fn () => ScheduledChangeEmail::create(
            $this->personalData->billingDetails($sponsor->detailsId()),
            $change,
            // the same price as the portal has just shown
            $sponsor->vatTreatment($this->clock->now()),
        ));
    }
}

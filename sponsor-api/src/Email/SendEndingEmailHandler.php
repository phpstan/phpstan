<?php declare(strict_types = 1);

namespace App\Email;

use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRepository;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler]
final readonly class SendEndingEmailHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private SponsorshipRepository $sponsorships,
        private PersonalDataRepository $personalData,
        private EmailClient $emails,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function __invoke(SendEndingEmail $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        $sponsorship = $this->sponsorships->load($id);
        $ending = $sponsorship->ending();
        if ($ending === null) {
            return;
        }

        $billing = $this->personalData->billingDetails($this->sponsors->load($sponsorship->sponsorId())->detailsId());
        $this->emails->sendOnce(EmailId::ofEnding($id, $ending), static fn (): Email => EndingEmail::create($billing, $ending));
        $this->emails->sendOnce(EmailId::ofTeamEnding($id, $ending), static fn (): Email => TeamEmail::ending($billing, $ending));
    }
}

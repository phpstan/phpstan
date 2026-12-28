<?php declare(strict_types = 1);

namespace App\Access;

use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsorship\PortalSponsorship;
use App\Sponsorship\PortalSponsorshipRepository;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Everything the portal shows. */
#[AsController]
final readonly class AccountController
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private PersonalDataRepository $personalData,
        private PortalSponsorshipRepository $sponsorships,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    #[Route('/account', name: 'account', methods: ['GET'])]
    public function __invoke(#[CurrentUser] SignedInSponsor $sponsor): Response
    {
        return new JsonResponse([
            'billing' => $this->personalData->billingDetails($this->sponsors->load($sponsor->id)->detailsId()),
            'sponsorships' => array_map(static fn (PortalSponsorship $sponsorship) => [
                'tier' => $sponsorship->plan?->tier->value,
                'frequency' => $sponsorship->plan?->frequency->value,
                'netPrice' => $sponsorship->netPrice,
                'status' => $sponsorship->status->value,
                'paidUntil' => $sponsorship->paidUntil?->format(DATE_ATOM),
                'scheduledPlan' => $sponsorship->scheduledPlan,
                'collection' => $sponsorship->collection?->value,
            ], $this->sponsorships->findBySponsor($sponsor->id)),
        ]);
    }
}

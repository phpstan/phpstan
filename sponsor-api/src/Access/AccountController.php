<?php declare(strict_types = 1);

namespace App\Access;

use App\Invoicing\PortalInvoiceRepository;
use App\Listing\ListingHandler;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsorship\PortalSponsorship;
use App\Sponsorship\PortalSponsorshipRepository;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\Serialize;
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
        private PortalInvoiceRepository $invoices,
        private ListingHandler $listings,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    #[Route('/account', name: 'account', methods: ['GET'])]
    #[Serialize]
    public function __invoke(#[CurrentUser] SignedInSponsor $sponsor): AccountResponse
    {
        $details = $this->sponsors->load($sponsor->id);

        return new AccountResponse(
            $this->personalData->billingDetails($details->detailsId()),
            $details->paymentMethod()?->toResponse(),
            array_map(static fn (PortalSponsorship $sponsorship) => $sponsorship->toResponse(), $this->sponsorships->findBySponsor($sponsor->id)),
            $this->invoices->findDueOn($sponsor->id),
            $this->invoices->findBySponsor($sponsor->id),
            $this->listings->show($sponsor->id),
        );
    }
}

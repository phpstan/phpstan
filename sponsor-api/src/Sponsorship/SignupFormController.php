<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Access\SignedInSponsor;
use App\Sponsor\CountryClient;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** What the form needs before it is shown. */
#[AsController]
final readonly class SignupFormController
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private PersonalDataRepository $personalData,
        private PortalSponsorshipRepository $sponsorships,
        private CountryClient $countries,
        #[Autowire(env: 'STRIPE_PUBLISHABLE_KEY')]
        private string $stripePublishableKey,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    #[Route('/signup-form', name: 'signup_form', methods: ['GET'])]
    #[Serialize]
    public function __invoke(Request $request, #[CurrentUser] ?SignedInSponsor $sponsor): SignupFormResponse
    {
        $ip = $request->getClientIp();

        return new SignupFormResponse(
            $ip === null ? null : $this->countries->guess($ip),
            $sponsor === null ? null : new SignupFormAccountResponse(
                $this->personalData->billingDetails($this->sponsors->load($sponsor->id)->detailsId()),
                $this->sponsorships->hasRunningPlan($sponsor->id),
                PortalSponsorship::lastPlan($this->sponsorships->findBySponsor($sponsor->id))?->asOffered(),
            ),
            $this->stripePublishableKey,
        );
    }
}

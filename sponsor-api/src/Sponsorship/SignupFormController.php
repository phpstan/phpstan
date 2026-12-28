<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Access\SignedInSponsor;
use App\Sponsor\CountryClient;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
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
    public function __invoke(Request $request, #[CurrentUser] ?SignedInSponsor $sponsor): Response
    {
        $ip = $request->getClientIp();

        return new JsonResponse([
            'country' => $ip === null ? null : $this->countries->guess($ip),
            'account' => $sponsor === null ? null : [
                'billing' => $this->personalData->billingDetails($this->sponsors->load($sponsor->id)->detailsId()),
                'isSponsoring' => $this->sponsorships->hasRunningPlan($sponsor->id),
            ],
            'stripePublishableKey' => $this->stripePublishableKey,
        ]);
    }
}

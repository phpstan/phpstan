<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsor\CountryClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/** What the form needs before it is shown. */
#[AsController]
final readonly class SignupFormController
{
    public function __construct(
        private CountryClient $countries,
        #[Autowire(env: 'STRIPE_PUBLISHABLE_KEY')]
        private string $stripePublishableKey,
    )
    {
    }

    #[Route('/signup-form', name: 'signup_form', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $ip = $request->getClientIp();

        return new JsonResponse([
            'country' => $ip === null ? null : $this->countries->guess($ip),
            'stripePublishableKey' => $this->stripePublishableKey,
        ]);
    }
}

<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Access\SignedInSponsor;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[AsController]
final readonly class SignupController
{
    public function __construct(private SignupHandler $handler, private RateLimiterFactoryInterface $visitorLimiter)
    {
    }

    #[Route('/sponsorships', name: 'signup', methods: ['POST'], format: 'json')]
    public function __invoke(Request $request, #[CurrentUser] SignedInSponsor $sponsor, #[MapRequestPayload(acceptFormat: 'json')] Signup $signup): Response
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();

        return new JsonResponse(['clientSecret' => $this->handler->handle($sponsor->id, $signup)], Response::HTTP_CREATED);
    }
}

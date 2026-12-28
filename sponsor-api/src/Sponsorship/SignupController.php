<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Access\SignedInSponsor;
use App\Payment\PaymentResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\Serialize;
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
    #[Serialize(Response::HTTP_CREATED)]
    public function __invoke(Request $request, #[CurrentUser] SignedInSponsor $sponsor, #[MapRequestPayload(acceptFormat: 'json')] Signup $signup): PaymentResponse
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();

        return new PaymentResponse($this->handler->handle($sponsor->id, $signup));
    }
}

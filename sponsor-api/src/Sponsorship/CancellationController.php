<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Access\SignedInSponsor;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The running sponsorship of whoever is signed in. */
#[AsController]
final readonly class CancellationController
{
    public function __construct(private CancellationHandler $handler, private RateLimiterFactoryInterface $visitorLimiter)
    {
    }

    #[Route('/sponsorship/cancellation', name: 'cancel', methods: ['POST'])]
    public function cancel(Request $request, #[CurrentUser] SignedInSponsor $sponsor): Response
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();
        $this->handler->cancel($sponsor->id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/sponsorship/cancellation', name: 'resume', methods: ['DELETE'])]
    public function resume(#[CurrentUser] SignedInSponsor $sponsor): Response
    {
        $this->handler->resume($sponsor->id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

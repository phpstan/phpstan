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

/** The running sponsorship of whoever is signed in. */
#[AsController]
final readonly class ChangeController
{
    public function __construct(private ChangeHandler $handler, private RateLimiterFactoryInterface $visitorLimiter)
    {
    }

    #[Route('/sponsorship/change/{tier}/{frequency}/{price}', name: 'change_price', methods: ['GET'])]
    #[Serialize]
    public function price(#[CurrentUser] SignedInSponsor $sponsor, Tier $tier, Frequency $frequency, int $price): ChangePricesResponse
    {
        return $this->handler->prices($sponsor->id, new Plan($tier, $frequency, $price));
    }

    #[Route('/sponsorship/change', name: 'change', methods: ['POST'], format: 'json')]
    #[Serialize]
    public function change(Request $request, #[CurrentUser] SignedInSponsor $sponsor, #[MapRequestPayload(acceptFormat: 'json')] ChangePayload $change): PaymentResponse
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();

        return new PaymentResponse($this->handler->change($sponsor->id, $change->plan, $change->expectedTotal));
    }

    #[Route('/sponsorship/change', name: 'change_drop', methods: ['DELETE'])]
    public function drop(#[CurrentUser] SignedInSponsor $sponsor): Response
    {
        $this->handler->dropScheduled($sponsor->id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

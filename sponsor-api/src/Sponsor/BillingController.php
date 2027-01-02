<?php declare(strict_types = 1);

namespace App\Sponsor;

use App\Access\SignedInSponsor;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The billing details of whoever is signed in. */
#[AsController]
final readonly class BillingController
{
    public function __construct(private BillingHandler $handler, private RateLimiterFactoryInterface $visitorLimiter)
    {
    }

    #[Route('/account/billing', name: 'billing_save', methods: ['PUT'], format: 'json')]
    #[Serialize]
    public function __invoke(Request $request, #[CurrentUser] SignedInSponsor $sponsor, #[MapRequestPayload(acceptFormat: 'json')] BillingDetails $billing): BillingSavedResponse
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();

        return new BillingSavedResponse($this->handler->save($sponsor->id, $billing));
    }
}

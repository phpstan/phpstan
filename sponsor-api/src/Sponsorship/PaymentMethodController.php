<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Access\SignedInSponsor;
use App\Payment\PaymentResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The card or the IBAN that pays for the running sponsorship. */
#[AsController]
final readonly class PaymentMethodController
{
    public function __construct(private PaymentMethodHandler $handler, private RateLimiterFactoryInterface $visitorLimiter)
    {
    }

    #[Route('/sponsorship/payment-method', name: 'payment_method_start', methods: ['POST'])]
    #[Serialize]
    public function start(Request $request, #[CurrentUser] SignedInSponsor $sponsor): PaymentMethodFormResponse
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();

        return $this->handler->start($sponsor->id);
    }

    /** Called once Stripe has saved it. */
    #[Route('/sponsorship/payment-method', name: 'payment_method_use', methods: ['PUT'])]
    #[Serialize]
    public function use(Request $request, #[CurrentUser] SignedInSponsor $sponsor): PaymentResponse
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();

        return new PaymentResponse($this->handler->useSaved($sponsor->id));
    }
}

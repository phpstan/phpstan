<?php declare(strict_types = 1);

namespace App\Access;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** Answers the same whether or not the address has an account. */
#[AsController]
final readonly class RequestSignInLinkController
{
    public function __construct(
        private MessageBusInterface $bus,
        private RateLimiterFactoryInterface $emailAddressLimiter,
        private RateLimiterFactoryInterface $visitorLimiter,
    )
    {
    }

    #[Route('/sign-in-links', name: 'request_sign_in_link', methods: ['POST'], format: 'json')]
    public function __invoke(Request $request, #[MapRequestPayload(acceptFormat: 'json')] EmailPayload $payload): Response
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();
        $this->emailAddressLimiter->create(strtolower($payload->email))->consume()->ensureAccepted();
        $this->bus->dispatch(new SendSignInLink($payload->email, false));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

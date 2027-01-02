<?php declare(strict_types = 1);

namespace App\Access;

use App\Sponsor\SponsorRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The address that the sponsor signs in with and gets our emails at. */
#[AsController]
final readonly class EmailChangeController
{
    public function __construct(
        private MessageBusInterface $bus,
        private ConfirmEmailChangeHandler $handler,
        private RateLimiterFactoryInterface $emailAddressLimiter,
        private RateLimiterFactoryInterface $visitorLimiter,
    )
    {
    }

    /** Answers the same whether or not the address has another account. */
    #[Route('/account/email', name: 'email_change', methods: ['POST'], format: 'json')]
    public function request(Request $request, #[CurrentUser] SignedInSponsor $sponsor, #[MapRequestPayload(acceptFormat: 'json')] EmailPayload $payload): Response
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();
        $this->emailAddressLimiter->create(strtolower($payload->email))->consume()->ensureAccepted();
        $this->bus->dispatch(new SendEmailChangeLink($sponsor->id->toString(), $payload->email));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** Works without a session, because the link may be opened on another device. */
    #[Route('/account/email', name: 'email_change_confirm', methods: ['PUT'], format: 'json')]
    public function confirm(#[MapRequestPayload(acceptFormat: 'json')] SignInPayload $payload): Response
    {
        $this->handler->handle(Token::fromString($payload->token) ?? throw new SponsorRefused('The link is no longer valid.'));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

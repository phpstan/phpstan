<?php declare(strict_types = 1);

namespace App\Access;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[AsController]
final readonly class SessionController
{
    public function __construct(
        private TokenStorage $tokens,
        private PasskeyStorage $passkeys,
        private PasskeyVerifier $verifier,
    ) {
    }

    /** What the dashboard should show first. */
    #[Route('/api/session', name: 'session', methods: ['GET'], format: 'json')]
    #[Serialize]
    public function show(#[CurrentUser] ?UserInterface $user): SessionResponse
    {
        return new SessionResponse($this->passkeys->find() !== null, $user !== null);
    }

    #[Route('/api/session/challenge', name: 'sign_in_challenge', methods: ['POST'], format: 'json')]
    #[Serialize]
    public function challenge(): SignInChallengeResponse
    {
        return new SignInChallengeResponse($this->tokens->issue(TokenPurpose::SignIn)->secret, $this->verifier->domain);
    }

    #[Route('/api/session', name: 'sign_in', methods: ['POST'], format: 'json')]
    public function signIn(#[MapRequestPayload(acceptFormat: 'json')] PasskeyPayload $payload): Response
    {
        $passkey = $this->passkeys->find();
        if ($passkey === null || !$this->tokens->take(TokenPurpose::SignIn, $payload->challenge)) {
            throw new AccessDeniedHttpException('The challenge is used or too old, or there is no passkey.');
        }
        if (!$this->passkeys->replace($passkey, by: $this->verifier->signIn($payload->credential, $payload->challenge, $passkey))) {
            throw new AccessDeniedHttpException('The passkey has changed in the meantime.');
        }

        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->setCookie(SessionCookie::create($this->tokens->issue(TokenPurpose::Session)));

        return $response;
    }

    #[Route('/api/session', name: 'sign_out', methods: ['DELETE'], format: 'json')]
    public function signOut(Request $request): Response
    {
        $this->tokens->take(TokenPurpose::Session, $request->cookies->getString(SessionCookie::NAME));

        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->setCookie(SessionCookie::delete());

        return $response;
    }
}

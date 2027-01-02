<?php declare(strict_types = 1);

namespace App\Access;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** The first visit, which creates the passkey. */
#[AsController]
final readonly class PasskeyController
{
    private const string EXISTS = 'The passkey has already been created.';

    public function __construct(
        private SetupCode $setupCode,
        private TokenStorage $tokens,
        private PasskeyStorage $passkeys,
        private PasskeyVerifier $verifier,
    ) {
    }

    /** Checks the code here, before the browser saves a passkey that we would refuse. */
    #[Route('/api/passkey/challenge', name: 'passkey_challenge', methods: ['POST'], format: 'json')]
    #[Serialize]
    public function challenge(#[MapRequestPayload(acceptFormat: 'json')] SetupPayload $payload): RegistrationChallengeResponse
    {
        if ($this->passkeys->find() !== null) {
            throw new ConflictHttpException(self::EXISTS);
        }
        if (!$this->setupCode->matches($payload->setupCode)) {
            throw new AccessDeniedHttpException('The setup code is wrong.');
        }

        return new RegistrationChallengeResponse(
            $this->tokens->issue(TokenPurpose::Registration)->secret,
            $this->verifier->domain,
            PasskeyVerifier::USER,
            PasskeyVerifier::ALGORITHMS,
        );
    }

    #[Route('/api/passkey', name: 'passkey', methods: ['POST'], format: 'json')]
    public function register(#[MapRequestPayload(acceptFormat: 'json')] PasskeyPayload $payload): Response
    {
        if (!$this->tokens->take(TokenPurpose::Registration, $payload->challenge)) {
            throw new AccessDeniedHttpException('The challenge is used or too old.');
        }
        if (!$this->passkeys->add($this->verifier->register($payload->credential, $payload->challenge))) {
            throw new ConflictHttpException(self::EXISTS);
        }

        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->setCookie(SessionCookie::create($this->tokens->issue(TokenPurpose::Session)));

        return $response;
    }
}

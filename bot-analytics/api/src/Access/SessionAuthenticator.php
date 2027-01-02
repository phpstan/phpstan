<?php declare(strict_types = 1);

namespace App\Access;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/** An expired session is the same as none, so that signing in works with it. */
final class SessionAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(private readonly TokenStorage $tokens)
    {
    }

    /** Null reads the session only when something asks who is signed in. */
    public function supports(Request $request): ?bool
    {
        return $request->cookies->has(SessionCookie::NAME) ? null : false;
    }

    public function authenticate(Request $request): Passport
    {
        if (!$this->tokens->isValid(TokenPurpose::Session, $request->cookies->getString(SessionCookie::NAME))) {
            throw new BadCredentialsException('The session is over.');
        }

        return new SelfValidatingPassport(new UserBadge(
            PasskeyVerifier::USER,
            static fn (string $identifier) => new InMemoryUser($identifier, null, ['ROLE_OWNER']),
        ));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return null;
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(['detail' => 'Sign in first.'], Response::HTTP_UNAUTHORIZED);
    }
}

<?php declare(strict_types = 1);

namespace App\Access;

use Patchlevel\EventSourcing\Repository\AggregateNotFound;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/** An expired session is the same as none, so that the public form still works with it. */
final readonly class SessionAuthenticator implements AuthenticatorInterface, AuthenticationEntryPointInterface
{
    /** @var Repository<Access> */
    private Repository $accesses;

    public function __construct(RepositoryManager $repositories, private ClockInterface $clock)
    {
        $this->accesses = $repositories->get(Access::class);
    }

    /** Null reads the session only when a controller asks who is signed in. */
    public function supports(Request $request): ?bool
    {
        return $request->cookies->has(SessionCookie::NAME) ? null : false;
    }

    public function authenticate(Request $request): Passport
    {
        $session = Token::fromString($request->cookies->getString(SessionCookie::NAME));
        if ($session === null || !$this->isSignedIn($session)) {
            throw new BadCredentialsException('The session is over.');
        }

        $sponsor = new SignedInSponsor($session->sponsorId);

        return new SelfValidatingPassport(new UserBadge($sponsor->getUserIdentifier(), static fn () => $sponsor));
    }

    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        $user = $passport->getUser();

        return new PostAuthenticationToken($user, $firewallName, $user->getRoles());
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
        return new JsonResponse(['error' => 'Sign in first.'], Response::HTTP_UNAUTHORIZED);
    }

    private function isSignedIn(Token $session): bool
    {
        try {
            return $this->accesses->load($session->sponsorId)->isSignedIn($session->hash(), $this->clock->now());
        } catch (AggregateNotFound) {
            return false;
        }
    }
}

<?php declare(strict_types = 1);

namespace App\Access;

use App\Infrastructure\Database\Transaction;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class SessionController
{
    /** @var Repository<Access> */
    private Repository $accesses;

    public function __construct(RepositoryManager $repositories, private Transaction $transaction, private ClockInterface $clock)
    {
        $this->accesses = $repositories->get(Access::class);
    }

    #[Route('/session', name: 'sign_in', methods: ['POST'], format: 'json')]
    public function signIn(#[MapRequestPayload(acceptFormat: 'json')] SignInPayload $payload): Response
    {
        $link = Token::fromString($payload->token);
        if ($link === null || !$this->accesses->has($link->sponsorId)) {
            throw new AccessRefused('The link is no longer valid.');
        }

        $session = Token::generate($link->sponsorId);
        $now = $this->clock->now();
        $this->transaction->run(function () use ($link, $session, $now): void {
            $access = $this->accesses->load($link->sponsorId);
            $access->signIn($link->hash(), $session->hash(), $now);
            $this->accesses->save($access);
        });

        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->setCookie(SessionCookie::create($session, $now));

        return $response;
    }

    #[Route('/session', name: 'sign_out', methods: ['DELETE'])]
    public function signOut(Request $request): Response
    {
        $session = Token::fromString($request->cookies->getString(SessionCookie::NAME));
        if ($session !== null && $this->accesses->has($session->sponsorId)) {
            $this->transaction->run(function () use ($session): void {
                $access = $this->accesses->load($session->sponsorId);
                $access->signOut($session->hash());
                $this->accesses->save($access);
            });
        }

        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->setCookie(SessionCookie::delete());

        return $response;
    }
}

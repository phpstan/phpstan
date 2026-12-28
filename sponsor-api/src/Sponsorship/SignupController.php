<?php declare(strict_types = 1);

namespace App\Sponsorship;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class SignupController
{
    public function __construct(private SignupHandler $handler)
    {
    }

    #[Route('/sponsorships', name: 'signup', methods: ['POST'], format: 'json')]
    public function __invoke(#[MapRequestPayload(acceptFormat: 'json')] Signup $signup): Response
    {
        return new JsonResponse(['clientSecret' => $this->handler->handle($signup)], Response::HTTP_CREATED);
    }
}

<?php declare(strict_types = 1);

namespace App\Access;

use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[AsController]
final readonly class ConfirmEmailController
{
    public function __construct(private ConfirmEmailHandler $handler, private ClockInterface $clock)
    {
    }

    #[Route('/email-confirmations/{id}', name: 'confirm_email', requirements: ['id' => Requirement::UUID], methods: ['POST'], format: 'json')]
    public function __invoke(string $id, #[MapRequestPayload(acceptFormat: 'json')] ConfirmEmailPayload $payload): Response
    {
        $session = $this->handler->handle($id, $payload->code, $payload->billing);
        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->setCookie(SessionCookie::create($session, $this->clock->now()));

        return $response;
    }
}

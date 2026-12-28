<?php declare(strict_types = 1);

namespace App\Access;

use App\Infrastructure\Database\Transaction;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** Answers the same whether or not the address has an account. */
#[AsController]
final readonly class RequestEmailConfirmationController
{
    public function __construct(
        private EmailConfirmationRepository $confirmations,
        private Transaction $transaction,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private RateLimiterFactoryInterface $emailAddressLimiter,
        private RateLimiterFactoryInterface $visitorLimiter,
    )
    {
    }

    #[Route('/email-confirmations', name: 'request_email_confirmation', methods: ['POST'], format: 'json')]
    #[Serialize(Response::HTTP_CREATED)]
    public function __invoke(Request $request, #[MapRequestPayload(acceptFormat: 'json')] EmailPayload $payload): EmailConfirmationResponse
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();
        $this->emailAddressLimiter->create(strtolower($payload->email))->consume()->ensureAccepted();

        $now = $this->clock->now();
        $confirmation = EmailConfirmation::request(Uuid::uuid4()->toString(), $payload->email, $now);
        $this->transaction->run(function () use ($confirmation, $now): void {
            $this->confirmations->deleteExpired($now);
            $this->confirmations->add($confirmation);
        });
        $this->bus->dispatch(new SendConfirmationEmail($confirmation->id));

        return new EmailConfirmationResponse($confirmation->id);
    }
}

<?php declare(strict_types = 1);

namespace App\Stripe;

use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use UnexpectedValueException;

/** Answers at once and leaves the work to the queue. */
#[AsController]
final readonly class StripeWebhookController
{
    public function __construct(
        private MessageBusInterface $bus,
        #[Autowire(env: 'STRIPE_WEBHOOK_SECRET')]
        private string $secret,
    )
    {
    }

    #[Route('/stripe/webhook', name: 'stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        try {
            $event = Webhook::constructEvent($request->getContent(), $request->headers->get('Stripe-Signature') ?? '', $this->secret);
        } catch (SignatureVerificationException | UnexpectedValueException $e) {
            throw new BadRequestHttpException('Not a webhook from Stripe.', $e);
        }

        $message = StripeWebhook::message($event);
        if ($message !== null) {
            $this->bus->dispatch($message);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

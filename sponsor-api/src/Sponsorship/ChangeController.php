<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Access\SignedInSponsor;
use App\Vat\Price;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The running sponsorship of whoever is signed in. */
#[AsController]
final readonly class ChangeController
{
    public function __construct(private ChangeHandler $handler, private RateLimiterFactoryInterface $visitorLimiter)
    {
    }

    #[Route('/sponsorship/change/{tier}/{frequency}', name: 'change_price', methods: ['GET'])]
    public function price(#[CurrentUser] SignedInSponsor $sponsor, Tier $tier, Frequency $frequency): Response
    {
        [$upgrade, $renewal] = $this->handler->prices($sponsor->id, new Plan($tier, $frequency));

        return new JsonResponse([
            'now' => $upgrade === null ? null : self::json($upgrade->price) + [
                'unused' => $upgrade->unused,
                'paidUntil' => $upgrade->paidUntil->format(DATE_ATOM),
            ],
            'renewal' => self::json($renewal),
        ]);
    }

    #[Route('/sponsorship/change', name: 'change', methods: ['POST'], format: 'json')]
    public function change(Request $request, #[CurrentUser] SignedInSponsor $sponsor, #[MapRequestPayload(acceptFormat: 'json')] ChangePayload $change): Response
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();

        return new JsonResponse(['clientSecret' => $this->handler->change($sponsor->id, $change->plan, $change->expectedTotal)]);
    }

    #[Route('/sponsorship/change', name: 'change_drop', methods: ['DELETE'])]
    public function drop(#[CurrentUser] SignedInSponsor $sponsor): Response
    {
        $this->handler->dropScheduled($sponsor->id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** @return array{net: int, vat: int, total: int} */
    private static function json(Price $price): array
    {
        return ['net' => $price->net, 'vat' => $price->vat, 'total' => $price->total];
    }
}

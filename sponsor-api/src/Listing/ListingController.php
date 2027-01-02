<?php declare(strict_types = 1);

namespace App\Listing;

use App\Access\SignedInSponsor;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The name in BACKERS.md and the logo of whoever is signed in. */
#[AsController]
final readonly class ListingController
{
    public function __construct(private ListingHandler $handler, private RateLimiterFactoryInterface $visitorLimiter)
    {
    }

    #[Route('/account/listing', name: 'listing_save', methods: ['PUT'], format: 'json')]
    public function save(#[CurrentUser] SignedInSponsor $sponsor, #[MapRequestPayload(acceptFormat: 'json')] ListingDetails $details): Response
    {
        $this->handler->changeName($sponsor->id, $details);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/account/listing', name: 'listing_remove', methods: ['DELETE'], format: 'json')]
    public function remove(#[CurrentUser] SignedInSponsor $sponsor): Response
    {
        $this->handler->removeName($sponsor->id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/account/logo', name: 'logo_submit', methods: ['POST'], format: 'json')]
    public function submitLogo(Request $request, #[CurrentUser] SignedInSponsor $sponsor, #[MapRequestPayload(acceptFormat: 'json')] LogoPayload $logo): Response
    {
        $this->visitorLimiter->create($request->getClientIp())->consume()->ensureAccepted();
        $this->handler->submitLogo($sponsor->id, Logo::fromBase64($logo->content));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

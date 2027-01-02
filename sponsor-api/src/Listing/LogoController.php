<?php declare(strict_types = 1);

namespace App\Listing;

use App\Access\SignedInSponsor;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The portal shows the sponsor their own logo in an <img>. */
#[AsController]
final readonly class LogoController
{
    public function __construct(private ListingHandler $handler, private FilesystemOperator $logosStorage)
    {
    }

    #[Route('/account/logo', name: 'logo_show', methods: ['GET'])]
    public function __invoke(#[CurrentUser] SignedInSponsor $sponsor): Response
    {
        $path = $this->handler->logoPath($sponsor->id) ?? throw new NotFoundHttpException('The sponsor has not sent a logo.');

        return new Response($this->logosStorage->read($path), headers: [
            'Content-Type' => str_ends_with($path, '.svg') ? 'image/svg+xml' : 'image/png',
            // an SVG may contain scripts, which would run on our domain if somebody opened the address itself
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

<?php declare(strict_types = 1);

namespace App\Listing;

use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;

/** For .github/workflows/sponsors.yml, which writes it to BACKERS.md. Public, so it has only what the sponsors want to publish. */
#[AsController]
final readonly class BackersController
{
    public function __construct(private BackerRepository $backers)
    {
    }

    #[Route('/backers', name: 'backers', methods: ['GET'])]
    #[Serialize]
    public function __invoke(): BackersResponse
    {
        return new BackersResponse($this->backers->findAll());
    }
}

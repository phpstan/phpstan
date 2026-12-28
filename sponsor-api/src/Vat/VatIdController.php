<?php declare(strict_types = 1);

namespace App\Vat;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/** Asked by the form as soon as a VAT ID is typed. */
#[AsController]
final readonly class VatIdController
{
    public function __construct(private ViesClient $vies)
    {
    }

    #[Route('/vat-ids/{country}/{vatId}', name: 'vat_id', requirements: ['country' => '[A-Z]{2}', 'vatId' => '[^/]{1,32}'], methods: ['GET'])]
    public function __invoke(string $country, string $vatId): Response
    {
        if (!VatTreatment::needsVies($country, $vatId)) {
            return new JsonResponse(['error' => 'VAT IDs of this country are not checked in VIES.'], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse(['answer' => match ($this->vies->check(VatId::fromInput($country, $vatId))->answer) {
            ViesAnswer::Registered => 'registered',
            ViesAnswer::NotRegistered => 'not-registered',
            ViesAnswer::Unavailable => 'unavailable',
        }]);
    }
}

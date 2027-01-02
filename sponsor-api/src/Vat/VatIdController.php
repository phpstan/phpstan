<?php declare(strict_types = 1);

namespace App\Vat;

use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** Asked by the form as soon as a VAT ID is typed. */
#[AsController]
final readonly class VatIdController
{
    public function __construct(private ViesClient $vies)
    {
    }

    #[Route('/vat-ids/{country}/{vatId}', name: 'vat_id', requirements: ['country' => '[A-Z]{2}', 'vatId' => '[^/]{1,32}'], methods: ['GET'])]
    #[Serialize]
    public function __invoke(string $country, string $vatId): VatIdResponse
    {
        if (!VatTreatment::needsVies($country, $vatId)) {
            throw new NotFoundHttpException('VAT IDs of this country are not checked in VIES.');
        }

        return new VatIdResponse($this->vies->check(VatId::fromInput($country, $vatId))->answer);
    }
}

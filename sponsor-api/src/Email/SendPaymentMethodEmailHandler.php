<?php declare(strict_types = 1);

namespace App\Email;

use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendPaymentMethodEmailHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(RepositoryManager $repositories, private PersonalDataRepository $personalData, private EmailClient $emails)
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function __invoke(SendPaymentMethodEmail $message): void
    {
        $sponsor = $this->sponsors->load(SponsorId::fromString($message->sponsorId));
        $method = $sponsor->paymentMethod();
        if ($method !== null) {
            $this->emails->sendOnce(EmailId::ofPaymentMethod($method), fn () => PaymentMethodEmail::create($this->personalData->billingDetails($sponsor->detailsId()), $method));
        }
    }
}

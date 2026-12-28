<?php declare(strict_types = 1);

namespace App\Email;

use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendDisputeEmailHandler
{
    /** @var Repository<Payment> */
    private Repository $payments;

    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(RepositoryManager $repositories, private PersonalDataRepository $personalData, private EmailClient $emails)
    {
        $this->payments = $repositories->get(Payment::class);
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function __invoke(SendDisputeEmail $message): void
    {
        $sponsorId = $this->payments->load(PaymentId::fromString($message->paymentId))->details()->sponsorId;
        $this->emails->sendOnce(EmailId::ofDispute($message->disputeId), fn () => TeamEmail::dispute(
            $this->personalData->billingDetails($this->sponsors->load($sponsorId)->detailsId()),
            $message,
        ));
    }
}

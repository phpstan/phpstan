<?php declare(strict_types = 1);

namespace App\Access;

use App\Email\OldAddressEmail;
use App\Sponsor\PersonalDataId;
use App\Sponsor\PersonalDataRepository;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendOldAddressNoticeHandler
{
    public function __construct(private PersonalDataRepository $personalData, private MailerInterface $mailer)
    {
    }

    public function __invoke(SendOldAddressNotice $message): void
    {
        $this->mailer->send(OldAddressEmail::create($this->personalData->billingDetails(PersonalDataId::fromString($message->detailsId))));
    }
}

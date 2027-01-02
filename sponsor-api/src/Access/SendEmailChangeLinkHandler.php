<?php declare(strict_types = 1);

namespace App\Access;

use App\Email\NewAddressEmail;
use App\Infrastructure\Database\Transaction;
use App\Sponsor\PersonalDataId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final readonly class SendEmailChangeLinkHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private Transaction $transaction,
        private AccountRepository $accounts,
        private PersonalDataRepository $personalData,
        private MailerInterface $mailer,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        #[Autowire(param: 'app.manage_url')]
        private string $manageUrl,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function __invoke(SendEmailChangeLink $message): void
    {
        $owner = $this->accounts->find($message->email);
        if ($owner !== null && $owner->toString() !== $message->sponsorId) {
            // as when somebody enters it in the form
            $this->bus->dispatch(new SendSignInLink($message->email, true));

            return;
        }

        $link = Token::generate(SponsorId::fromString($message->sponsorId));
        $emailId = PersonalDataId::generate();
        $now = $this->clock->now();
        $this->transaction->run(function () use ($message, $link, $emailId, $now): void {
            $sponsor = $this->sponsors->load($link->sponsorId);
            $this->personalData->addBillingDetails($emailId, $link->sponsorId, $this->personalData->billingDetails($sponsor->detailsId())->withEmail($message->email));
            $sponsor->requestEmailChange($emailId, $link->hash(), $now);
            $this->sponsors->save($sponsor);
        });
        $this->mailer->send(NewAddressEmail::create($message->email, $this->manageUrl . '#email=' . $link->toString()));
    }
}

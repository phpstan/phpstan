<?php declare(strict_types = 1);

namespace App\Access;

use App\Email\SignInEmail;
use App\Infrastructure\Database\Transaction;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendSignInLinkHandler
{
    /** @var Repository<Access> */
    private Repository $accesses;

    public function __construct(
        RepositoryManager $repositories,
        private Transaction $transaction,
        private AccountRepository $accounts,
        private MailerInterface $mailer,
        private ClockInterface $clock,
        #[Autowire(param: 'app.manage_url')]
        private string $manageUrl,
    )
    {
        $this->accesses = $repositories->get(Access::class);
    }

    public function __invoke(SendSignInLink $message): void
    {
        $sponsorId = $this->accounts->find($message->email);
        if ($sponsorId === null) {
            return;
        }

        $link = Token::generate($sponsorId);
        $now = $this->clock->now();
        $this->transaction->run(function () use ($link, $now): void {
            $access = $this->accesses->load($link->sponsorId);
            $access->requestLink($link->hash(), $now);
            $this->accesses->save($access);
        });
        // browsers do not send what is after # to any server
        $this->mailer->send(SignInEmail::create($message->email, $this->manageUrl . '#' . $link->toString(), $message->fromForm));
    }
}

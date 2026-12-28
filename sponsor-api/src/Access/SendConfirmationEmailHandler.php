<?php declare(strict_types = 1);

namespace App\Access;

use App\Email\ConfirmationEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final readonly class SendConfirmationEmailHandler
{
    public function __construct(
        private EmailConfirmationRepository $confirmations,
        private AccountRepository $accounts,
        private MessageBusInterface $bus,
        private MailerInterface $mailer,
        #[Autowire(param: 'kernel.secret')]
        private string $key,
    )
    {
    }

    public function __invoke(SendConfirmationEmail $message): void
    {
        $confirmation = $this->confirmations->find($message->confirmationId);
        if ($confirmation === null) {
            return;
        }

        if ($this->accounts->find($confirmation->email) !== null) {
            $this->bus->dispatch(new SendSignInLink($confirmation->email, true));

            return;
        }

        // a repeated message sends another code, and the last one is valid
        $code = sprintf('%06d', random_int(0, 999_999));
        $this->confirmations->setCode($confirmation->id, EmailConfirmation::hash($confirmation->id, $code, $this->key));
        $this->mailer->send(ConfirmationEmail::create($confirmation->email, $code));
    }
}

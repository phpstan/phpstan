<?php declare(strict_types = 1);

namespace App\Email;

use App\Infrastructure\Database\Transaction;
use Closure;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

final readonly class EmailClient
{
    /** @var Repository<SentEmail> */
    private Repository $emails;

    /** @param TransportInterface $transport the mailer does not return the ID of the message */
    public function __construct(RepositoryManager $repositories, private Transaction $transaction, private TransportInterface $transport)
    {
        $this->emails = $repositories->get(SentEmail::class);
    }

    /** @param Closure(): Email $create */
    public function sendOnce(EmailId $id, Closure $create): void
    {
        if ($this->emails->has($id)) {
            return;
        }

        $sent = $this->transport->send($create());
        $this->transaction->run(function () use ($id, $sent): void {
            $this->emails->save(SentEmail::sent($id, $sent?->getMessageId() ?? ''));
        });
    }
}

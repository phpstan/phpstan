<?php declare(strict_types = 1);

namespace App\Email;

use App\Email\Event\EmailSent;
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Aggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

#[Aggregate('email')]
final class SentEmail extends BasicAggregateRoot
{
    #[Id]
    private EmailId $id;

    public static function sent(EmailId $id, string $messageId): self
    {
        $self = new self();
        $self->recordThat(new EmailSent($id, $messageId));

        return $self;
    }

    #[Apply]
    protected function applySent(EmailSent $event): void
    {
        $this->id = $event->id;
    }
}

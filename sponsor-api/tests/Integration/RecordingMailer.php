<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/** Keeps the emails unrendered, because their templates are not committed. */
final class RecordingMailer implements MailerInterface
{
    /** @var list<Email> */
    public array $emails = [];

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        if ($message instanceof Email) {
            $this->emails[] = $message;
        }
    }
}

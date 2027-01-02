<?php declare(strict_types = 1);

namespace App\Email\Event;

use App\Email\EmailId;
use Patchlevel\EventSourcing\Attribute\Event;

/** The mail provider accepted it. */
#[Event('email.sent')]
final readonly class EmailSent
{
    /** @param string $messageId given by the provider */
    public function __construct(public EmailId $id, public string $messageId)
    {
    }
}

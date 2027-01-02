<?php declare(strict_types = 1);

namespace App\Infrastructure\Projection;

use Patchlevel\EventSourcing\Message\Message;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Loads a projection's row, passes it with the event to the pure projection, and saves the result. */
#[AutoconfigureTag(self::class)]
interface Projector
{
    /** @param Message<object> $message of any stream; a projector ignores the streams it does not read */
    public function project(Message $message): void;

    /** Deletes what the projection knows from this stream, before it is projected again. */
    public function reset(string $stream): void;
}

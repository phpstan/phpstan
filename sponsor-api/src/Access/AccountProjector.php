<?php declare(strict_types = 1);

namespace App\Access;

use App\Infrastructure\Projection\Projector;
use App\Sponsor\Event\SponsorRegistered;
use App\Sponsor\PersonalDataRepository;
use Patchlevel\EventSourcing\Message\Message;

final readonly class AccountProjector implements Projector
{
    private const string STREAM_PREFIX = 'sponsor-';

    public function __construct(private AccountRepository $accounts, private PersonalDataRepository $personalData)
    {
    }

    public function project(Message $message): void
    {
        $event = $message->event();
        if ($event instanceof SponsorRegistered) {
            $this->accounts->add($event->id->toString(), $this->personalData->billingDetails($event->detailsId)->email);
        }
    }

    public function reset(string $stream): void
    {
        if (str_starts_with($stream, self::STREAM_PREFIX)) {
            $this->accounts->delete(substr($stream, strlen(self::STREAM_PREFIX)));
        }
    }
}

<?php declare(strict_types = 1);

namespace App\Access;

use App\Infrastructure\Projection\Projector;
use App\Sponsor\Event\EmailChanged;
use App\Sponsor\Event\SponsorRegistered;
use App\Sponsor\PersonalDataRepository;
use Patchlevel\EventSourcing\Message\Message;
use Patchlevel\EventSourcing\Store\Header\StreamNameHeader;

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
            $this->accounts->save($event->id->toString(), $this->personalData->billingDetails($event->detailsId)->email);
        } elseif ($event instanceof EmailChanged) {
            $this->accounts->save($this->sponsorId($message->header(StreamNameHeader::class)->streamName), $this->personalData->billingDetails($event->detailsId)->email);
        }
    }

    public function reset(string $stream): void
    {
        if (str_starts_with($stream, self::STREAM_PREFIX)) {
            $this->accounts->delete($this->sponsorId($stream));
        }
    }

    private function sponsorId(string $stream): string
    {
        return substr($stream, strlen(self::STREAM_PREFIX));
    }
}

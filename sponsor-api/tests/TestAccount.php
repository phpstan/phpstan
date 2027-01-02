<?php declare(strict_types = 1);

namespace App\Tests;

use App\Access\Access;
use App\Access\SessionCookie;
use App\Access\Token;
use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\BrowserKit\Cookie;

/** A sponsor who confirmed their email in the form. */
final readonly class TestAccount
{
    private function __construct(public SponsorId $id, public Cookie $session)
    {
    }

    public static function create(
        RepositoryManager $repositories,
        Transaction $transaction,
        PersonalDataRepository $personalData,
        BillingDetails $billing,
        DateTimeImmutable $signedInAt = new DateTimeImmutable(),
    ): self
    {
        $session = Token::generate(SponsorId::generate());
        $transaction->run(static function () use ($repositories, $personalData, $billing, $session, $signedInAt): void {
            $detailsId = PersonalDataId::generate();
            $personalData->addBillingDetails($detailsId, $session->sponsorId, $billing);
            $repositories->get(Sponsor::class)->save(Sponsor::register($session->sponsorId, $detailsId, $billing->country));
            $repositories->get(Access::class)->save(Access::open($session->sponsorId, $session->hash(), $signedInAt));
        });

        return new self($session->sponsorId, new Cookie(SessionCookie::NAME, $session->toString()));
    }
}

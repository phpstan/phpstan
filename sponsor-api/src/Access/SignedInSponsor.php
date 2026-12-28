<?php declare(strict_types = 1);

namespace App\Access;

use App\Sponsor\SponsorId;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Security\Core\User\UserInterface;

/** Not a service, so that controllers get the current one. */
#[Exclude]
final readonly class SignedInSponsor implements UserInterface
{
    public function __construct(public SponsorId $id)
    {
    }

    public function getUserIdentifier(): string
    {
        return 'sponsor-' . $this->id->toString();
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return ['ROLE_SPONSOR'];
    }
}

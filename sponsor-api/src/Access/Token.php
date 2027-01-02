<?php declare(strict_types = 1);

namespace App\Access;

use App\Sponsor\SponsorId;

/** What a sign-in link or a session cookie holds: whose it is, and a secret of which we keep only the hash. */
final readonly class Token
{
    private function __construct(public SponsorId $sponsorId, private string $secret)
    {
    }

    public static function generate(SponsorId $sponsorId): self
    {
        return new self($sponsorId, bin2hex(random_bytes(32)));
    }

    /** Null when we have never made such a token. */
    public static function fromString(string $token): ?self
    {
        return preg_match('/^([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})\.([0-9a-f]{64})$/D', $token, $matches) === 1
            ? new self(SponsorId::fromString($matches[1]), $matches[2])
            : null;
    }

    public function toString(): string
    {
        return $this->sponsorId->toString() . '.' . $this->secret;
    }

    public function hash(): string
    {
        return hash('sha256', $this->secret);
    }
}

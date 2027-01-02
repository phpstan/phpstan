<?php declare(strict_types = 1);

namespace App\Access;

use DateTimeImmutable;

/** A secret given to the browser, of which we keep only the hash. */
final readonly class Token
{
    public function __construct(public TokenPurpose $purpose, public string $secret, public DateTimeImmutable $expiresAt)
    {
    }

    public static function issue(TokenPurpose $purpose, DateTimeImmutable $now): self
    {
        return new self($purpose, bin2hex(random_bytes(32)), $purpose->expiresAt($now));
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /** DynamoDB deletes expired items with a delay of up to days. */
    public function isValid(DateTimeImmutable $now): bool
    {
        return $now < $this->expiresAt;
    }
}

<?php declare(strict_types = 1);

namespace App\Access;

use App\Sponsor\BillingDetails;
use DateTimeImmutable;

/** The step of the form in which a visitor proves that the address is theirs. Not an event, because there is no sponsor yet. */
final readonly class EmailConfirmation
{
    private const string LASTS = '+15 minutes';
    private const int MAXIMUM_ATTEMPTS = 5;

    /**
     * @param ?string $codeHash null until the code is sent, and forever when the address already has an account
     * @param int $attempts including the current one
     */
    public function __construct(
        public string $id,
        public string $email,
        public ?string $codeHash,
        public int $attempts,
        public DateTimeImmutable $expiresAt,
    )
    {
    }

    public static function request(string $id, string $email, DateTimeImmutable $now): self
    {
        return new self($id, $email, null, 0, $now->modify(self::LASTS));
    }

    /** There are only a million codes, so the hash needs a key that is not in the database. */
    public static function hash(string $id, string $code, string $key): string
    {
        return hash_hmac('sha256', $id . $code, $key);
    }

    public function isConfirmed(BillingDetails $billing, string $code, string $key, DateTimeImmutable $now): bool
    {
        return $this->codeHash !== null
            && $this->attempts <= self::MAXIMUM_ATTEMPTS
            && $now < $this->expiresAt
            && $billing->email === $this->email
            && hash_equals($this->codeHash, self::hash($this->id, $code, $key));
    }
}

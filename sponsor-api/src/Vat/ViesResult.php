<?php declare(strict_types = 1);

namespace App\Vat;

final readonly class ViesResult
{
    /** @param ?non-empty-string $consultationNumber proves that we asked; VIES gives it only for a registered VAT ID */
    private function __construct(public ViesAnswer $answer, public ?string $consultationNumber)
    {
    }

    /** @param array<mixed> $reply the decoded JSON of VIES's REST API */
    public static function fromReply(array $reply): self
    {
        $valid = $reply['valid'] ?? null;
        if ($valid === true) {
            $number = $reply['requestIdentifier'] ?? null;

            return new self(ViesAnswer::Registered, is_string($number) && $number !== '' ? $number : null);
        }

        // VIES calls a VAT ID in the wrong format an error
        if ($valid === false || in_array(['error' => 'INVALID_INPUT'], (array) ($reply['errorWrappers'] ?? []), true)) {
            return new self(ViesAnswer::NotRegistered, null);
        }

        return self::unavailable();
    }

    public static function unavailable(): self
    {
        return new self(ViesAnswer::Unavailable, null);
    }
}

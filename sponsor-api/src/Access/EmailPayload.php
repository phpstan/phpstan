<?php declare(strict_types = 1);

namespace App\Access;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class EmailPayload
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_HTML5)]
        #[Assert\Length(max: 254)]
        public string $email,
    )
    {
    }
}

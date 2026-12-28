<?php declare(strict_types = 1);

namespace App\Sponsor;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class BillingDetails
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 200)]
        public string $name,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_HTML5)]
        #[Assert\Length(max: 254)]
        public string $email,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 200)]
        public string $street,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 100)]
        public string $city,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 20)]
        public string $postalCode,
        #[Assert\NotBlank]
        // Kosovo has no official ISO code
        #[Assert\AtLeastOneOf([new Assert\Country(), new Assert\EqualTo('XK')])]
        public string $country,
        #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
        #[Assert\Length(max: 32)]
        public ?string $vatId,
    )
    {
    }

    public function equals(self $other): bool
    {
        return get_object_vars($this) === get_object_vars($other);
    }

    public function withEmail(string $email): self
    {
        return clone($this, ['email' => $email]);
    }

    /** Whether the country and the VAT ID, which decide the VAT, are the same. */
    public function isTaxedLike(self $other): bool
    {
        return $this->country === $other->country && $this->vatId === $other->vatId;
    }
}

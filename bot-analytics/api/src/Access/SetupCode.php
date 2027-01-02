<?php declare(strict_types = 1);

namespace App\Access;

use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Proves that who creates the passkey has access to our AWS account. Without it, the first visitor would own the dashboard. */
final readonly class SetupCode
{
    public function __construct(#[SensitiveParameter] #[Autowire(env: 'SETUP_CODE')] private string $code)
    {
    }

    /** Nothing matches a code that is not configured. */
    public function matches(#[SensitiveParameter] string $code): bool
    {
        return $this->code !== '' && hash_equals($this->code, $code);
    }
}

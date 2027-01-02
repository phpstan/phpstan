<?php declare(strict_types = 1);

namespace App\Access;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\AttributesBasedUserProviderInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Decides which threads of Amp may use the MCP server. Anyone with an Amp account can get a token for it that
 * is signed by Amp, so a valid signature alone proves nothing.
 *
 * @implements AttributesBasedUserProviderInterface<InMemoryUser>
 * @see https://ampcode.com/docs/customize/mcp#amp-workload-identity
 */
final readonly class AmpUserProvider implements AttributesBasedUserProviderInterface
{
    public const string ROLE = 'ROLE_AMP';

    public function __construct(
        #[Autowire(env: 'MCP_PROJECT_ID')]
        private string $projectId,
        #[Autowire(env: 'MCP_USER_ID')]
        private string $userId,
    ) {
    }

    /** @param array<mixed> $attributes the verified claims of the token */
    public function loadUserByIdentifier(string $identifier, array $attributes = []): UserInterface
    {
        $required = [
            'project_id' => $this->projectId,
            'user_id' => $this->userId,
            // sent by Amp itself; any program in an orb can get a token with "exchanged"
            'token_use' => 'mcp',
            // what the thread reads must not be seen or asked for by others
            'thread_visibility' => 'private',
            'thread_non_owner_can_influence' => false,
        ];
        foreach ($required as $claim => $value) {
            if (($attributes[$claim] ?? null) !== $value) {
                throw new UserNotFoundException(sprintf('The claim %s of the token is not the allowed one.', $claim));
            }
        }

        return new InMemoryUser($identifier, null, [self::ROLE]);
    }

    /** Every request has its own token, so there is nothing to refresh. */
    public function refreshUser(UserInterface $user): UserInterface
    {
        throw new UnsupportedUserException();
    }

    public function supportsClass(string $class): bool
    {
        return false;
    }
}

<?php declare(strict_types = 1);

namespace App\Tests\Unit\Access;

use App\Access\AmpUserProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(AmpUserProvider::class)]
final class AmpUserProviderTest extends TestCase
{
    private const array CLAIMS = [
        'project_id' => 'project',
        'user_id' => 'user',
        'token_use' => 'mcp',
        'thread_visibility' => 'private',
        'thread_non_owner_can_influence' => false,
    ];

    private AmpUserProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new AmpUserProvider('project', 'user');
    }

    public function testLetsInAPrivateThreadOfTheOwner(): void
    {
        $user = $this->provider->loadUserByIdentifier('thread', self::CLAIMS);

        self::assertSame('thread', $user->getUserIdentifier());
        self::assertSame(['ROLE_AMP'], $user->getRoles());
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('otherClaims')]
    public function testRefusesEveryoneElse(array $claims, string $claim): void
    {
        $this->expectException(UserNotFoundException::class);
        $this->expectExceptionMessageIs('The claim ' . $claim . ' of the token is not the allowed one.');
        $this->provider->loadUserByIdentifier('thread', $claims);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function otherClaims(): iterable
    {
        yield 'another project' => [['project_id' => 'other'] + self::CLAIMS, 'project_id'];
        yield 'another user' => [['user_id' => 'other'] + self::CLAIMS, 'user_id'];
        yield 'a program in an orb' => [['token_use' => 'exchanged'] + self::CLAIMS, 'token_use'];
        yield 'a public thread' => [['thread_visibility' => 'public_unlisted'] + self::CLAIMS, 'thread_visibility'];
        yield 'a thread where others can write' => [['thread_non_owner_can_influence' => true] + self::CLAIMS, 'thread_non_owner_can_influence'];
        foreach (array_keys(self::CLAIMS) as $claim) {
            yield 'without ' . $claim => [array_diff_key(self::CLAIMS, [$claim => true]), $claim];
        }
    }

    public function testRefreshesNobody(): void
    {
        self::assertFalse($this->provider->supportsClass(InMemoryUser::class));

        $this->expectException(UnsupportedUserException::class);
        $this->provider->refreshUser(new InMemoryUser('thread', null));
    }
}

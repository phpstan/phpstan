<?php declare(strict_types = 1);

namespace App\Access;

use AsyncAws\DynamoDb\DynamoDbClient;
use AsyncAws\DynamoDb\Enum\ReturnValue;
use AsyncAws\DynamoDb\ValueObject\AttributeValue;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Challenges and sessions. DynamoDB deletes them by their expiresAt. */
final readonly class TokenStorage
{
    public function __construct(
        private DynamoDbClient $dynamoDb,
        #[Autowire(env: 'ACCESS_TABLE')]
        private string $table,
        private ClockInterface $clock,
    ) {
    }

    public function issue(TokenPurpose $purpose): Token
    {
        $token = Token::issue($purpose, $this->clock->now());
        $this->dynamoDb->putItem([
            'TableName' => $this->table,
            'Item' => [...self::key($purpose, $token->secret), 'expiresAt' => ['N' => (string) $token->expiresAt->getTimestamp()]],
        ])->resolve();

        return $token;
    }

    public function isValid(TokenPurpose $purpose, string $secret): bool
    {
        return $this->check($purpose, $secret, $this->dynamoDb->getItem([
            'TableName' => $this->table,
            'Key' => self::key($purpose, $secret),
            'ConsistentRead' => true,
        ])->getItem());
    }

    /** Deletes the token and says whether it was valid, which is true only once. */
    public function take(TokenPurpose $purpose, string $secret): bool
    {
        return $this->check($purpose, $secret, $this->dynamoDb->deleteItem([
            'TableName' => $this->table,
            'Key' => self::key($purpose, $secret),
            'ReturnValues' => ReturnValue::ALL_OLD,
        ])->getAttributes());
    }

    /** @param array<string, AttributeValue> $item empty when there is none */
    private function check(TokenPurpose $purpose, string $secret, array $item): bool
    {
        $expiresAt = ($item['expiresAt'] ?? null)?->getN();

        return $expiresAt !== null && new Token($purpose, $secret, new DateTimeImmutable('@' . $expiresAt))->isValid($this->clock->now());
    }

    /** @return array{id: array{S: string}} */
    private static function key(TokenPurpose $purpose, string $secret): array
    {
        return ['id' => ['S' => $purpose->value . '#' . Token::hash($secret)]];
    }
}

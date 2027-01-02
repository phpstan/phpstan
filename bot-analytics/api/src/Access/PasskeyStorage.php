<?php declare(strict_types = 1);

namespace App\Access;

use AsyncAws\DynamoDb\DynamoDbClient;
use AsyncAws\DynamoDb\Exception\ConditionalCheckFailedException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The only passkey. Deleting its item in AWS lets the dashboard be set up again. */
final readonly class PasskeyStorage
{
    private const array KEY = ['id' => ['S' => 'passkey']];

    public function __construct(
        private DynamoDbClient $dynamoDb,
        #[Autowire(env: 'ACCESS_TABLE')]
        private string $table,
    ) {
    }

    public function find(): ?string
    {
        $item = $this->dynamoDb->getItem(['TableName' => $this->table, 'Key' => self::KEY, 'ConsistentRead' => true])->getItem();

        return ($item['passkey'] ?? null)?->getS();
    }

    /** False when there already is one, also when two browsers create it at once. */
    public function add(string $passkey): bool
    {
        return $this->put($passkey, ['ConditionExpression' => 'attribute_not_exists(id)']);
    }

    /** False when the passkey has been used or deleted in the meantime. */
    public function replace(string $passkey, string $by): bool
    {
        return $this->put($by, [
            'ConditionExpression' => 'passkey = :passkey',
            'ExpressionAttributeValues' => [':passkey' => ['S' => $passkey]],
        ]);
    }

    /** @param array{ConditionExpression: string, ExpressionAttributeValues?: array<string, array{S: string}>} $condition */
    private function put(string $passkey, array $condition): bool
    {
        try {
            $this->dynamoDb->putItem([
                'TableName' => $this->table,
                'Item' => [...self::KEY, 'passkey' => ['S' => $passkey]],
                ...$condition,
            ])->resolve();
        } catch (ConditionalCheckFailedException) {
            return false;
        }

        return true;
    }
}

<?php declare(strict_types = 1);

namespace App\Tests;

use AsyncAws\DynamoDb\DynamoDbClient;
use AsyncAws\DynamoDb\Exception\ResourceNotFoundException;

/** The table as it should be in AWS, where it also needs Time to Live on expiresAt. */
final readonly class LocalTable
{
    public static function recreate(DynamoDbClient $dynamoDb, string $table): void
    {
        try {
            $dynamoDb->deleteTable(['TableName' => $table])->resolve();
        } catch (ResourceNotFoundException) {
            // the first run
        }

        $dynamoDb->createTable([
            'TableName' => $table,
            'AttributeDefinitions' => [['AttributeName' => 'id', 'AttributeType' => 'S']],
            'KeySchema' => [['AttributeName' => 'id', 'KeyType' => 'HASH']],
            'BillingMode' => 'PAY_PER_REQUEST',
        ])->resolve();
    }
}

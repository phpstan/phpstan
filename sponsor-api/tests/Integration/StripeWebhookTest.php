<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Stripe\StripeCatalog;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use Stripe\WebhookSignature;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The endpoint up to the first call to Stripe. */
#[CoversNothing]
final class StripeWebhookTest extends WebTestCase
{
    public function testUnsignedRequestIsRefused(): void
    {
        $client = self::createClient();
        $client->request('POST', '/stripe/webhook', server: ['HTTP_STRIPE_SIGNATURE' => 't=1,v1=abc'], content: '{"object":"event"}');

        self::assertResponseStatusCodeSame(400);
    }

    public function testCustomerOfProIsIgnored(): void
    {
        $client = self::createClient();
        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM event_store');
        self::send($client, 'invoice.paid', ['object' => 'invoice', 'id' => 'in_pro', 'metadata' => []]);
        self::send($client, 'customer.created', ['object' => 'customer', 'id' => 'cus_pro']);

        self::assertNothingRecorded();
    }

    public function testSponsorshipOfAnotherDatabaseIsIgnored(): void
    {
        $client = self::createClient();
        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM event_store');
        self::send($client, 'customer.subscription.deleted', [
            'object' => 'subscription',
            'id' => 'sub_other',
            'cancellation_details' => null,
            'metadata' => StripeCatalog::METADATA + [StripeCatalog::SPONSORSHIP_ID => '01a2bc0b-40b2-72a3-b9ca-f5aaa95630cb'],
        ]);

        self::assertNothingRecorded();
    }

    /** @param array<string, mixed> $object */
    private static function send(KernelBrowser $client, string $type, array $object): void
    {
        $payload = json_encode(['object' => 'event', 'id' => 'evt_1', 'type' => $type, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $client->request('POST', '/stripe/webhook', server: [
            'HTTP_STRIPE_SIGNATURE' => WebhookSignature::generateSignatureHeader($payload, 'whsec_missing'),
        ], content: $payload);

        self::assertResponseStatusCodeSame(204);
    }

    private static function assertNothingRecorded(): void
    {
        self::assertSame(0, self::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM event_store'));
    }
}

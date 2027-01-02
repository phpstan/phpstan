<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Access\SessionCookie;
use App\Access\TokenPurpose;
use App\Access\TokenStorage;
use App\Tests\LocalTable;
use AsyncAws\DynamoDb\DynamoDbClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Needs DynamoDB Local, see CLAUDE.md. Starts with an empty table. */
abstract class ApiTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    protected const string TABLE = 'analytics-test';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime('2027-01-02 11:42:10 UTC');
        $this->client = self::createClient(server: ['HTTPS' => 'on']);
        LocalTable::recreate(self::getContainer()->get(DynamoDbClient::class), self::TABLE);
    }

    protected function signIn(): void
    {
        $session = self::getContainer()->get(TokenStorage::class)->issue(TokenPurpose::Session);
        $this->client->getCookieJar()->set(new Cookie(SessionCookie::NAME, $session->secret, domain: 'localhost', secure: true));
    }
}

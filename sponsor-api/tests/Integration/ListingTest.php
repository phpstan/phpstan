<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\SponsorId;
use App\Sponsorship\EndReason;
use App\Sponsorship\Frequency;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Tests\TestAccount;
use App\Tests\TestPlan;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** The name in BACKERS.md and the logo. */
#[CoversNothing]
final class ListingTest extends WebTestCase
{
    private const array DETAILS = ['name' => 'Beispiel & Söhne', 'url' => 'https://beispiel.example/?a=1'];

    private KernelBrowser $client;

    private SponsorId $sponsorId;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTPS' => 'on']);
        $this->client->disableReboot();
        foreach (['event_store', 'personal_data', 'portal_sponsorship', 'account', 'listing_details', 'backer', 'cache_items'] as $table) {
            self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM ' . $table);
        }

        $this->sponsorId = $this->signInAsNewSponsor('billing@beispiel.example');
    }

    public function testOnlyRunningSponsorsWhoAskedAreListed(): void
    {
        $id = $this->startSponsorship(Tier::BronzeCompany);
        self::assertSame([], $this->backers());

        $this->request('PUT', '/account/listing', ['name' => 'Old', 'url' => null], 204);
        $this->request('PUT', '/account/listing', self::DETAILS, 204);
        $listed = [['tier' => 'bronze-company'] + self::DETAILS];
        self::assertSame($listed, $this->backers());
        self::assertSame(['details' => self::DETAILS, 'logoSentAt' => null], $this->get('/account')['listing']);

        self::assertNotNull(self::$kernel);
        new CommandTester(new Application(self::$kernel)->find('app:projections:rebuild'))->execute([]);
        self::assertSame($listed, $this->backers());

        $this->request('DELETE', '/account/listing', [], 204);
        self::assertSame([], $this->backers());
        self::assertSame(['details' => null, 'logoSentAt' => null], $this->get('/account')['listing']);

        $this->request('PUT', '/account/listing', self::DETAILS, 204);
        $this->change($id, static function (Sponsorship $sponsorship): void {
            $sponsorship->end(EndReason::NotPaid);
        });
        self::assertSame([], $this->backers());
    }

    public function testInvalidDetailsAreRefused(): void
    {
        foreach ([['name' => ' '], ['name' => str_repeat('a', 101)], ['url' => 'javascript:alert(1)'], ['url' => 'beispiel'], ['url' => '']] as $invalid) {
            $this->request('PUT', '/account/listing', $invalid + self::DETAILS, 422);
        }

        $this->client->getCookieJar()->clear();
        $this->request('PUT', '/account/listing', self::DETAILS, 401);
        $this->request('DELETE', '/account/listing', [], 401);
        $this->request('POST', '/account/logo', ['content' => base64_encode('<svg/>')], 401);
        $this->client->request('GET', '/account/logo');
        self::assertResponseStatusCodeSame(401);
    }

    public function testLogoBelongsToCompanyTiers(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"/>';
        $logo = ['content' => base64_encode($svg)];
        $this->request('POST', '/account/logo', $logo, 422);
        $this->startSponsorship(Tier::BronzeCompany);
        $this->request('POST', '/account/logo', ['content' => base64_encode('GIF89a')], 422);
        self::assertQueuedEmailCount(0);
        $this->client->request('GET', '/account/logo');
        self::assertResponseStatusCodeSame(404);
        $this->request('POST', '/account/logo', $logo, 204);

        $listing = $this->get('/account')['listing'];
        self::assertIsArray($listing);
        self::assertIsString($listing['logoSentAt']);
        self::assertSame(1, $this->sentEmails());
        $this->request('POST', '/account/logo', $logo, 204);
        self::assertSame(1, $this->sentEmails(), 'the same logo again');

        $this->assertLogo($svg, 'image/svg+xml');
        $png = "\x89PNG\r\n\x1a\nrest";
        $this->request('POST', '/account/logo', ['content' => base64_encode($png)], 204);
        $this->assertLogo($png, 'image/png');
        $this->request('POST', '/account/logo', $logo, 204);
        $this->assertLogo($svg, 'image/svg+xml');
        self::assertSame(3, $this->sentEmails(), 'back to the first logo');

        // nobody else sees it
        $this->signInAsNewSponsor('other@beispiel.example');
        $this->client->request('GET', '/account/logo');
        self::assertResponseStatusCodeSame(404);
    }

    /** As .github/workflows/sponsors.yml does it. */
    public function testBackersFile(): void
    {
        $this->startSponsorship(Tier::BronzeCompany);
        $this->request('PUT', '/account/listing', ['name' => "<!-- direct-bronze -->\n\n\$1 & \"Söhne\"", 'url' => 'https://beispiel.example/?a=1&b=2'], 204);
        $path = tempnam(sys_get_temp_dir(), 'backers');
        self::assertIsString($path);
        copy(dirname(__DIR__, 3) . '/BACKERS.md', $path);

        foreach ([1, 2] as $run) {
            $this->client->request('GET', '/backers');
            $this->updateBackers($path, (string) $this->client->getResponse()->getContent());
            self::assertStringContainsString(
                "\n<!-- direct-bronze --><li><a href=\"https://beispiel.example/?a=1&amp;b=2\">&lt;!-- direct-bronze --&gt; \$1 &amp; &quot;Söhne&quot;</a></li>\n<!-- direct-bronze -->\n",
                (string) file_get_contents($path),
                'run ' . $run,
            );
        }

        $this->updateBackers($path, '{"backers":[]}');
        self::assertStringContainsString("\n<!-- direct-bronze --><!-- direct-bronze -->\n", (string) file_get_contents($path));
        unlink($path);
    }

    private function sentEmails(): mixed
    {
        return self::getContainer()->get(Connection::class)->fetchOne("SELECT COUNT(*) FROM event_store WHERE event_name = 'email.sent'");
    }

    private function signInAsNewSponsor(string $email): SponsorId
    {
        $account = TestAccount::create(
            self::getContainer()->get('test.repository_manager'),
            self::getContainer()->get(Transaction::class),
            self::getContainer()->get(PersonalDataRepository::class),
            new BillingDetails('Beispiel GmbH', $email, 'Hauptstraße 1', 'Berlin', '10115', 'DE', null),
        );
        $this->client->getCookieJar()->set($account->session);

        return $account->id;
    }

    private function assertLogo(string $content, string $type): void
    {
        $this->client->request('GET', '/account/logo');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', $type);
        self::assertStringEndsWith('; sandbox', (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertSame($content, $this->client->getResponse()->getContent());
    }

    private function updateBackers(string $path, string $response): void
    {
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/update-backers', $path], [['pipe', 'r'], STDOUT, STDERR], $pipes);
        self::assertIsResource($process);
        self::assertIsResource($pipes[0]);
        fwrite($pipes[0], $response);
        fclose($pipes[0]);
        self::assertSame(0, proc_close($process));
    }

    /** By bank transfer, which is active at once. */
    private function startSponsorship(Tier $tier): SponsorshipId
    {
        $id = SponsorshipId::generate();
        self::getContainer()->get(Transaction::class)->run(fn () => self::getContainer()->get('test.repository_manager')->get(Sponsorship::class)->save(
            Sponsorship::startByTransfer($id, $this->sponsorId, TestPlan::of($tier, Frequency::Annual), 'DE', new DateTimeImmutable()),
        ));

        return $id;
    }

    /** @param Closure(Sponsorship): void $change */
    private function change(SponsorshipId $id, Closure $change): void
    {
        self::getContainer()->get(Transaction::class)->run(static function () use ($id, $change): void {
            $sponsorships = self::getContainer()->get('test.repository_manager')->get(Sponsorship::class);
            $sponsorship = $sponsorships->load($id);
            $change($sponsorship);
            $sponsorships->save($sponsorship);
        });
    }

    private function backers(): mixed
    {
        return $this->get('/backers')['backers'];
    }

    /** @param array<string, ?string> $body */
    private function request(string $method, string $path, array $body, int $status): void
    {
        $this->client->jsonRequest($method, $path, $body);
        self::assertResponseStatusCodeSame($status, $method . ' ' . $path);
    }

    /** @return array<mixed> */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }
}

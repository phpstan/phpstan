<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataRepository;
use App\Tests\TestAccount;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** The whole life of two sponsorships paid by bank transfer, one after the other. There must be no other test that creates a recurring invoice. */
#[CoversNothing]
final class TransferTest extends WebTestCase
{
    private const array BILLING = ['name' => 'Test', 'email' => 'test@example.com', 'street' => 'Street 1', 'city' => 'City', 'postalCode' => '10115', 'country' => 'DE', 'vatId' => 'DE100'];

    private FakturoidTestAccount $fakturoid;

    private int $seenEvents = 0;

    public function testLife(): void
    {
        $this->fakturoid = FakturoidTestAccount::connect();
        $this->fakturoid->deleteGenerators();
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            new JsonMockResponse(['valid' => true, 'requestIdentifier' => 'WAPIAAAAY1']),
            // asked by both daily commands before the renewal
            new JsonMockResponse(['valid' => false]),
            new JsonMockResponse(['valid' => false]),
            // the second signup
            new JsonMockResponse(['valid' => true, 'requestIdentifier' => 'WAPIAAAAY2']),
        ]));
        foreach (['event_store', 'personal_data', 'portal_sponsorship', 'account', 'cache_items'] as $table) {
            self::connection()->executeStatement('DELETE FROM ' . $table);
        }

        $container = self::getContainer();
        $account = TestAccount::create($container->get('test.repository_manager'), $container->get(Transaction::class), $container->get(PersonalDataRepository::class), new BillingDetails(...self::BILLING));
        $client->getCookieJar()->set($account->session);

        try {
            $this->live($client);
        } finally {
            Clock::set(new NativeClock());
            $this->fakturoid->deleteGenerators();
            foreach (self::connection()->fetchFirstColumn('SELECT id FROM portal_sponsorship') as $id) {
                foreach ($this->fakturoid->transferInvoices(self::string($id)) as $invoice) {
                    $this->fakturoid->takeInvoices((string) $invoice['custom_id']);
                }
            }
        }
    }

    private function live(KernelBrowser $client): void
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Prague'));

        self::signUp($client);
        self::assertSame([
            'sponsor.registered', 'access.signed_in', 'sponsor.vat_id_checked', 'sponsorship.started', 'sponsorship.activated',
            'sponsorship.fakturoid_generator_linked', 'payment.requested', 'invoice.issued', 'invoice.pdf_stored', 'email.sent',
        ], $this->newEvents());

        $id = self::string(self::connection()->fetchOne('SELECT id FROM portal_sponsorship'));
        [$first] = $this->fakturoid->transferInvoices($id);
        $day = $today->format('d. m. Y');
        $nextYear = $today->modify('+1 year');
        self::assertSame(
            ['open', 1200.0, 1200.0, ['phpstan-sponsorship', 'bronze-company', 'customer-eu', 'reverse-charge'], sprintf('PHPStan Sponsorship: Bronze Company Sponsor, %s - %s', $day, $nextYear->format('d. m. Y'))],
            [$first['status'], (float) $first['subtotal'], (float) $first['total'], $first['tags'], $first['lines'][0]['name']],
        );
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('Invoice for your PHPStan sponsorship', $email->getSubject());
        self::assertStringContainsString('IBAN', self::string($email->getTextBody()));
        self::assertStringStartsWith('%PDF-', $email->getAttachments()[0]->getBody());

        $this->sync();
        self::assertSame([], $this->newEvents(), 'nothing is done twice');
        self::assertCount(1, $this->fakturoid->transferInvoices($id));

        // the money arrives, and a payment matched by mistake is removed
        $this->fakturoid->payInvoice($first['id'], $today->format('Y-m-d'));
        $this->sync();
        self::assertSame(['payment.succeeded'], $this->newEvents());
        $this->fakturoid->removePayment($first['id']);
        $this->sync();
        self::assertSame(['payment.reverted'], $this->newEvents());

        // an upgrade on the first day costs the whole difference
        $client->request('GET', '/sponsorship/change/silver-company/annual');
        self::assertResponseIsSuccessful();
        self::assertEquals([
            'now' => ['price' => ['net' => 2400_00, 'vat' => 0, 'total' => 2400_00], 'unused' => 1200_00, 'paidUntil' => $nextYear->format('Y-m-d') . 'T00:00:00+00:00'],
            'renewal' => ['net' => 3600_00, 'vat' => 0, 'total' => 3600_00],
        ], json_decode(self::string($client->getResponse()->getContent()), true, flags: JSON_THROW_ON_ERROR));
        $client->jsonRequest('POST', '/sponsorship/change', ['plan' => ['tier' => 'silver-company', 'frequency' => 'annual'], 'expectedTotal' => 2400_00]);
        self::assertResponseIsSuccessful();
        self::assertSame(['sponsorship.changed', 'payment.requested', 'invoice.issued', 'sponsorship.upgrade_invoiced', 'invoice.pdf_stored', 'email.sent'], $this->newEvents());
        $invoices = $this->fakturoid->transferInvoices($id);
        self::assertCount(2, $invoices);
        self::assertSame(2400.0, (float) $invoices[1]['total']);
        $generatorId = self::generatorId();
        $generator = $this->fakturoid->generator($generatorId);
        self::assertSame(['3600.0', ['phpstan-sponsorship', 'silver-company', 'customer-eu', 'reverse-charge']], [$generator['subtotal'], $generator['tags']]);
        self::assertIsArray($generator['lines']);
        self::assertCount(1, $generator['lines']);

        // the first invoice is not paid in time
        $this->fakturoid->changeInvoice($first['id'], ['issued_on' => $today->modify('-20 days')->format('Y-m-d')]);
        $this->sync();
        self::assertSame(['sponsorship.fell_overdue', 'email.sent'], $this->newEvents());
        foreach ($invoices as $invoice) {
            $this->fakturoid->payInvoice($invoice['id'], $today->format('Y-m-d'));
        }

        $this->sync();
        self::assertSame(['payment.succeeded', 'payment.succeeded', 'sponsorship.overdue_resolved'], $this->newEvents());

        // two weeks before the next invoice, the VAT ID is no longer registered
        Clock::set(new MockClock($nextYear->modify('-10 days')));
        $this->sync();
        self::assertSame(['sponsor.vat_id_checked'], $this->newEvents());
        $generator = $this->fakturoid->generator($generatorId);
        self::assertSame(
            ['4356.0', ['phpstan-sponsorship', 'silver-company', 'customer-eu'], false],
            [$generator['total'], $generator['tags'], $generator['transferred_tax_liability']],
        );
        $this->command('app:renewals:check-vat');
        self::assertSame(['sponsor.vat_id_checked', 'email.sent'], $this->newEvents());
        Clock::set(new NativeClock());

        // Fakturoid cannot be moved to the next year, so this stands for the invoice the generator issues then
        $this->fakturoid->createInvoice([
            'custom_id' => $id,
            'subject_id' => $first['subject_id'],
            'issued_on' => $nextYear->format('Y-m-d'),
            'due' => 14,
            'currency' => 'EUR',
            'tags' => $generator['tags'],
            'lines' => [['name' => 'Next year', 'quantity' => 1, 'unit_price' => 3600, 'vat_rate' => 21]],
        ]);
        $this->sync();
        self::assertSame(['payment.requested', 'invoice.issued', 'sponsorship.renewed', 'invoice.pdf_stored', 'email.sent'], $this->newEvents());
        self::assertSame(
            $today->modify('+2 years')->format('Y-m-d'),
            new DateTimeImmutable(self::string(self::connection()->fetchOne('SELECT paid_until FROM portal_sponsorship')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d'),
        );

        // we end it by deleting the generator
        $this->fakturoid->deleteGenerator($generatorId);
        $this->sync();
        self::assertSame(['sponsorship.ended', 'email.sent'], $this->newEvents());
        $this->sync();
        self::assertSame([], $this->newEvents());

        $this->liveAgain($client, $nextYear);
    }

    /** The same sponsor starts another one, cancels it, and it runs out. */
    private function liveAgain(KernelBrowser $client, DateTimeImmutable $nextYear): void
    {
        self::signUp($client);
        self::assertSame([
            'sponsor.vat_id_checked', 'sponsorship.started', 'sponsorship.activated',
            'sponsorship.fakturoid_generator_linked', 'payment.requested', 'invoice.issued', 'invoice.pdf_stored', 'email.sent',
        ], $this->newEvents());
        $generatorId = self::generatorId();
        self::assertTrue($this->fakturoid->generator($generatorId)['active']);

        $client->request('POST', '/sponsorship/cancellation');
        self::assertResponseStatusCodeSame(204);
        self::assertSame(['sponsorship.cancelled', 'email.sent'], $this->newEvents());
        self::assertFalse($this->fakturoid->generator($generatorId)['active']);
        $this->sync();
        self::assertSame([], $this->newEvents());

        $client->request('DELETE', '/sponsorship/cancellation');
        self::assertResponseStatusCodeSame(204);
        self::assertSame(['sponsorship.resumed'], $this->newEvents());
        $generator = $this->fakturoid->generator($generatorId);
        self::assertSame([true, $nextYear->format('Y-m-d')], [$generator['active'], $generator['next_occurrence_on']]);

        $client->request('POST', '/sponsorship/cancellation');
        self::assertSame(['sponsorship.cancelled', 'email.sent'], $this->newEvents());
        Clock::set(new MockClock($nextYear->modify('+1 day')));
        $this->sync();
        self::assertSame(['sponsorship.ended', 'email.sent'], $this->newEvents());
        self::assertNotContains($generatorId, $this->fakturoid->generatorIds());
    }

    private static function signUp(KernelBrowser $client): void
    {
        $client->jsonRequest('POST', '/sponsorships', [
            'billing' => self::BILLING,
            'plan' => ['tier' => 'bronze-company', 'frequency' => 'annual'],
            'oneTimeAmount' => null,
            'expectedTotal' => 1200_00,
            'byTransfer' => true,
        ]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('{"clientSecret":null}', $client->getResponse()->getContent());
    }

    /** Of the latest sponsorship. */
    private static function generatorId(): int
    {
        $id = self::connection()->fetchOne("SELECT event_payload::json->>'fakturoidGeneratorId' FROM event_store WHERE event_name = 'sponsorship.fakturoid_generator_linked' ORDER BY id DESC LIMIT 1");
        self::assertIsNumeric($id);

        return (int) $id;
    }

    private function sync(): void
    {
        $this->command('app:transfers:sync');
    }

    private function command(string $name): void
    {
        self::assertNotNull(self::$kernel);
        $tester = new CommandTester(new Application(self::$kernel)->find($name));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
    }

    /** @return list<mixed> those recorded since the last call */
    private function newEvents(): array
    {
        $events = self::connection()->fetchFirstColumn('SELECT event_name FROM event_store ORDER BY id');
        $new = array_slice($events, $this->seenEvents);
        $this->seenEvents = count($events);

        return $new;
    }

    private static function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private static function string(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }
}

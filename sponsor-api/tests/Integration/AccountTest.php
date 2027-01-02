<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Infrastructure\Database\Transaction;
use App\Invoicing\Event\CreditNoteIssued;
use App\Invoicing\FakturoidInvoice;
use App\Invoicing\Invoice;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use App\Sponsor\SponsorId;
use App\Sponsorship\SponsorshipId;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\MailerInterface;

/** Confirming an address, signing in and out, and what visitors who own no account can try. */
#[CoversNothing]
final class AccountTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const array BILLING = [
        'name' => 'Beispiel GmbH',
        'email' => 'Billing@beispiel.example',
        'street' => 'Hauptstraße 1',
        'city' => 'Berlin',
        'postalCode' => '10115',
        'country' => 'DE',
        'vatId' => null,
    ];

    private KernelBrowser $client;

    private RecordingMailer $mailer;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTPS' => 'on']);
        $this->client->disableReboot();
        $this->mailer = new RecordingMailer();
        self::getContainer()->set(MailerInterface::class, $this->mailer);
        foreach (['event_store', 'personal_data', 'portal_sponsorship', 'portal_invoice', 'account', 'email_confirmation', 'cache_items'] as $table) {
            self::connection()->executeStatement('DELETE FROM ' . $table);
        }
    }

    public function testConfirmedAddressIsAnAccountWithoutSponsorship(): void
    {
        $id = $this->requestCode();
        self::assertSame([], self::events());
        $this->confirm($id, $this->sentCode());

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['access.signed_in', 'sponsor.registered'], self::events());
        self::assertSame(['billing' => self::BILLING, 'paymentMethod' => null, 'sponsorships' => [], 'transferDueOn' => null, 'invoices' => [], 'listing' => ['details' => null, 'logoSentAt' => null]], $this->get('/account'));
        self::assertSame(['billing' => self::BILLING, 'isSponsoring' => false, 'lastPlan' => null], $this->get('/signup-form')['account']);

        // the code works once
        $this->confirm($id, $this->sentCode());
        self::assertResponseStatusCodeSame(403);
    }

    public function testOnlyARunningSponsorshipCanBeChanged(): void
    {
        $requests = [
            ['GET', '/sponsorship/change/gold-company/annual/600000', []],
            ['POST', '/sponsorship/change', ['plan' => ['tier' => 'gold-company', 'frequency' => 'annual', 'price' => 6000_00], 'expectedTotal' => null]],
            ['DELETE', '/sponsorship/change', []],
        ];
        foreach ($requests as [$method, $path, $body]) {
            $this->client->jsonRequest($method, $path, $body);
            self::assertResponseStatusCodeSame(401, $method . ' ' . $path);
        }

        $this->createAccount();
        foreach ($requests as [$method, $path, $body]) {
            $this->client->jsonRequest($method, $path, $body);
            self::assertResponseStatusCodeSame(422, $method . ' ' . $path);
        }
    }

    public function testAddressWithAnAccountGetsASignInLinkInstead(): void
    {
        $this->createAccount();
        $this->client->getCookieJar()->clear();

        $id = $this->requestCode('billing@BEISPIEL.example');
        $email = $this->lastEmail();
        self::assertSame('You already have a PHPStan sponsor account', $email->getSubject());
        $this->confirm($id, '');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/account');
        self::assertResponseStatusCodeSame(401);

        $this->client->jsonRequest('POST', '/session', ['token' => self::token($email)]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(self::BILLING, $this->get('/account')['billing']);
    }

    public function testTwoTabsCreateOneAccount(): void
    {
        $first = $this->requestCode();
        $firstCode = $this->sentCode();
        $second = $this->requestCode();
        $secondCode = $this->sentCode();

        $this->confirm($first, $firstCode);
        self::assertResponseStatusCodeSame(204);
        $this->confirm($second, $secondCode);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, self::connection()->fetchOne('SELECT COUNT(*) FROM account'));
        self::assertSame(1, self::connection()->fetchOne('SELECT COUNT(*) FROM personal_data'));
    }

    public function testCodeStopsWorkingAfterFiveWrongOnes(): void
    {
        $id = $this->requestCode();
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->confirm($id, 'wrong');
            self::assertResponseStatusCodeSame(403);
        }

        $this->confirm($id, $this->sentCode());
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], self::events());
    }

    public function testCodeOfOneAddressDoesNotConfirmAnother(): void
    {
        $this->confirm($this->requestCode(), $this->sentCode(), ['email' => 'somebody@else.example']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testLinkWorksOnceAndSignOutEndsTheSession(): void
    {
        $this->createAccount();
        $this->client->getCookieJar()->clear();
        $this->client->jsonRequest('POST', '/sign-in-links', ['email' => self::BILLING['email']]);
        self::assertResponseStatusCodeSame(204);
        $token = self::token($this->lastEmail());

        $this->client->jsonRequest('POST', '/session', ['token' => $token]);
        self::assertResponseStatusCodeSame(204);
        $session = $this->client->getCookieJar()->get('__Host-sponsor');
        self::assertNotNull($session);
        $this->client->jsonRequest('POST', '/session', ['token' => $token]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('DELETE', '/session');
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->client->getCookieJar()->get('__Host-sponsor'));

        // a stolen copy of the cookie is worthless now, and the public form still works with it
        $this->client->getCookieJar()->set($session);
        $this->client->request('GET', '/account');
        self::assertResponseStatusCodeSame(401);
        self::assertNull($this->get('/signup-form')['account']);
    }

    public function testSessionExpires(): void
    {
        $this->createAccount();
        self::mockTime(new DateTimeImmutable('+31 days'));

        $this->client->request('GET', '/account');
        self::assertResponseStatusCodeSame(401);
    }

    public function testUnknownAddressGetsTheSameAnswerAndNoEmail(): void
    {
        $this->client->jsonRequest('POST', '/sign-in-links', ['email' => 'nobody@example.com']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->mailer->emails);
    }

    public function testOneAddressGetsFiveEmailsAtMost(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->requestCode();
        }

        // however it is written, and whichever form asks
        $this->client->jsonRequest('POST', '/email-confirmations', ['email' => 'BILLING@beispiel.example']);
        self::assertResponseStatusCodeSame(429);
        $this->client->jsonRequest('POST', '/sign-in-links', ['email' => self::BILLING['email']]);
        self::assertResponseStatusCodeSame(429);
        self::assertCount(5, $this->mailer->emails);
    }

    public function testExpiredCodesAreDeleted(): void
    {
        $this->requestCode();
        self::mockTime(new DateTimeImmutable('+16 minutes'));
        $id = $this->requestCode();

        self::assertSame([$id], self::connection()->fetchFirstColumn('SELECT id FROM email_confirmation'));
    }

    public function testRebuildKeepsAccounts(): void
    {
        $this->createAccount();
        self::connection()->executeStatement("UPDATE account SET email = 'wrong'");

        self::assertNotNull(self::$kernel);
        new CommandTester(new Application(self::$kernel)->find('app:projections:rebuild'))->execute([]);

        self::assertSame(['billing@beispiel.example'], self::connection()->fetchFirstColumn('SELECT email FROM account'));
    }

    public function testBillingDetailsAreSaved(): void
    {
        $this->client->jsonRequest('PUT', '/account/billing', self::BILLING);
        self::assertResponseStatusCodeSame(401);

        $this->createAccount();
        $changed = ['name' => 'Příklad s.r.o.', 'country' => 'CZ', 'vatId' => 'CZ12345678'] + self::BILLING;
        foreach ([1, 2] as $attempt) {
            $this->client->jsonRequest('PUT', '/account/billing', $changed);
            self::assertResponseIsSuccessful('attempt ' . $attempt);
            self::assertSame(['renewal' => null], $this->body());
        }

        self::assertEquals($changed, $this->get('/account')['billing']);
        self::assertSame(['access.signed_in', 'sponsor.billing_details_changed', 'sponsor.registered'], self::events());

        foreach ([['email' => 'somebody@else.example'], ['name' => ' '], ['country' => 'YY']] as $invalid) {
            $this->client->jsonRequest('PUT', '/account/billing', $invalid + $changed);
            self::assertResponseStatusCodeSame(422);
        }

        self::assertEquals($changed, $this->get('/account')['billing']);
    }

    public function testEmailChangesOnceTheNewAddressIsConfirmed(): void
    {
        $this->client->jsonRequest('POST', '/account/email', ['email' => 'new@beispiel.example']);
        self::assertResponseStatusCodeSame(401);

        $this->createAccount();
        $this->client->jsonRequest('POST', '/account/email', ['email' => 'New@beispiel.example']);
        self::assertResponseStatusCodeSame(204);
        $email = $this->lastEmail();
        self::assertSame('New@beispiel.example', $email->getTo()[0]->getAddress());
        self::assertSame(self::BILLING, $this->get('/account')['billing']);

        // changed before the link is opened, on another device
        $billing = ['street' => 'Hauptstraße 2'] + self::BILLING;
        $this->client->jsonRequest('PUT', '/account/billing', $billing);
        self::assertResponseIsSuccessful();
        $session = $this->client->getCookieJar()->get('__Host-sponsor');
        self::assertNotNull($session);
        $this->client->getCookieJar()->clear();
        $token = self::emailToken($email);
        foreach (['wrong', substr($token, 0, -1) . (str_ends_with($token, '0') ? '1' : '0'), '01941f29-7c00-7000-8000-000000000002.' . str_repeat('a', 64)] as $invalid) {
            $this->confirmEmailChange($invalid, 422);
        }

        $this->confirmEmailChange($token, 204);
        $this->confirmEmailChange($token, 422);
        $notice = $this->lastEmail();
        self::assertSame(['Your PHPStan sponsorship has a new email', self::BILLING['email']], [$notice->getSubject(), $notice->getTo()[0]->getAddress()]);

        $this->client->getCookieJar()->set($session);
        self::assertEquals(['email' => 'New@beispiel.example'] + $billing, $this->get('/account')['billing']);
        $count = count($this->mailer->emails);
        $this->client->jsonRequest('POST', '/sign-in-links', ['email' => self::BILLING['email']]);
        self::assertCount($count, $this->mailer->emails);
        $this->client->jsonRequest('POST', '/sign-in-links', ['email' => 'new@beispiel.example']);
        self::assertSame('Sign in to your PHPStan sponsorship', $this->lastEmail()->getSubject());
    }

    public function testAddressOfAnotherAccountIsNotTakenOver(): void
    {
        $this->createAccount();
        $this->client->jsonRequest('POST', '/account/email', ['email' => 'other@example.com']);
        $token = self::emailToken($this->lastEmail());

        // somebody registers it before the link is opened
        $this->createAccount('other@example.com');
        $this->confirmEmailChange($token, 422);
        self::assertSame('other@example.com', $this->account()['email']);
        self::assertSame(['billing@beispiel.example', 'other@example.com'], self::accounts());

        // the owner of the address is told, not whoever asks
        $this->client->jsonRequest('POST', '/account/email', ['email' => self::BILLING['email']]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('You already have a PHPStan sponsor account', $this->lastEmail()->getSubject());
    }

    public function testRebuildKeepsAccountsThatExchangedAnAddress(): void
    {
        $this->createAccount();
        $this->client->jsonRequest('POST', '/account/email', ['email' => 'second@example.com']);
        $this->confirmEmailChange(self::emailToken($this->lastEmail()), 204);
        // free again
        $this->createAccount();
        $before = self::connection()->fetchAllKeyValue('SELECT sponsor_id, email FROM account ORDER BY sponsor_id');
        self::assertSame(['second@example.com', 'billing@beispiel.example'], array_values($before));

        self::assertNotNull(self::$kernel);
        new CommandTester(new Application(self::$kernel)->find('app:projections:rebuild'))->execute([]);

        self::assertSame($before, self::connection()->fetchAllKeyValue('SELECT sponsor_id, email FROM account ORDER BY sponsor_id'));
    }

    public function testOnlyARunningSponsorshipHasACard(): void
    {
        foreach ([401, 422] as $status) {
            foreach (['POST', 'PUT'] as $method) {
                $this->client->request($method, '/sponsorship/payment-method');
                self::assertResponseStatusCodeSame($status);
            }

            if ($status === 401) {
                $this->createAccount();
            }
        }
    }

    private function confirmEmailChange(string $token, int $status): void
    {
        $this->client->jsonRequest('PUT', '/account/email', ['token' => $token]);
        self::assertResponseStatusCodeSame($status);
    }

    private static function emailToken(TemplatedEmail $email): string
    {
        self::assertSame('Confirm your new email', $email->getSubject());
        $token = self::token($email);
        self::assertStringStartsWith('email=', $token);

        return substr($token, strlen('email='));
    }

    /** @return array<mixed> */
    private function account(): array
    {
        $billing = $this->get('/account')['billing'];
        self::assertIsArray($billing);

        return $billing;
    }

    /** @return list<mixed> */
    private static function accounts(): array
    {
        return self::connection()->fetchFirstColumn('SELECT email FROM account ORDER BY email');
    }

    public function testInvoicesBelongToTheirSponsor(): void
    {
        $this->createAccount();
        $sponsorId = self::connection()->fetchOne('SELECT sponsor_id FROM account');
        self::assertIsString($sponsorId);
        $paid = self::savePayment(SponsorId::fromString($sponsorId), true, '2026-12-01');
        $unpaid = self::savePayment(SponsorId::fromString($sponsorId), false, '2027-01-11');
        self::savePayment(SponsorId::generate(), false, '2026-12-02');
        $foreign = self::savePayment(SponsorId::generate(), true);
        $creditNote = 're_' . substr($paid, 3);
        $invoices = [
            ['id' => $creditNote, 'number' => '2026-0002', 'paidOn' => '2026-12-29', 'total' => -20_00, 'hasPdf' => true, 'isCreditNote' => true],
            ['id' => $paid, 'number' => '2026-0001', 'paidOn' => '2026-12-28', 'total' => 60_50, 'hasPdf' => true, 'isCreditNote' => false],
        ];

        $account = $this->get('/account');
        self::assertSame($invoices, $account['invoices']);
        self::assertSame('2027-01-11', $account['transferDueOn']);
        self::assertNotNull(self::$kernel);
        new CommandTester(new Application(self::$kernel)->find('app:projections:rebuild'))->execute([]);
        self::assertSame($account, $this->get('/account'));

        $this->client->request('GET', sprintf('/invoices/%s/pdf', $paid));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=PHPStan-invoice-2026-0001.pdf');
        self::assertSame('PDF of ' . $paid, $this->client->getResponse()->getContent());
        $this->client->request('GET', sprintf('/invoices/%s/pdf', $creditNote));
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=PHPStan-credit-note-2026-0002.pdf');
        self::assertSame('PDF of ' . $creditNote, $this->client->getResponse()->getContent());

        foreach ([$unpaid, $foreign, 're_' . substr($foreign, 3), 'in_unknown'] as $id) {
            $this->client->request('GET', sprintf('/invoices/%s/pdf', $id));
            self::assertResponseStatusCodeSame(404, $id);
        }

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', sprintf('/invoices/%s/pdf', $paid));
        self::assertResponseStatusCodeSame(401);
    }

    private static function savePayment(SponsorId $sponsorId, bool $isPaid, ?string $dueOn = null): string
    {
        $id = PaymentId::fromString('in_' . bin2hex(random_bytes(8)));
        $repositories = self::getContainer()->get('test.repository_manager');
        self::getContainer()->get(Transaction::class)->run(static function () use ($repositories, $id, $sponsorId, $isPaid, $dueOn): void {
            $payment = Payment::request($id, $sponsorId, SponsorshipId::generate(), PaymentPurpose::OneTime, null, 50_00, 60_50, VatTreatment::Czech, null, $dueOn);
            if ($isPaid) {
                $payment->succeeded(new DateTimeImmutable('2026-12-28T12:00:00Z'), PaymentMethodType::Card, null);
                $invoice = Invoice::issue($id, new FakturoidInvoice(1, '2026-0001'), VatTreatment::Czech, []);
                $invoice->pdfStored($id->toString() . '.pdf');
                $creditNote = 're_' . substr($id->toString(), 3);
                $invoice->creditNoteIssued(new CreditNoteIssued($sponsorId, $creditNote, 2, '2026-0002', 20_00, '2026-12-29', $creditNote . '.pdf'));
                $repositories->get(Invoice::class)->save($invoice);
            }

            $repositories->get(Payment::class)->save($payment);
        });
        if ($isPaid) {
            foreach ([$id->toString(), 're_' . substr($id->toString(), 3)] as $document) {
                self::getContainer()->get('invoices.storage')->write($document . '.pdf', 'PDF of ' . $document);
            }
        }

        return $id->toString();
    }

    private function createAccount(string $email = self::BILLING['email']): void
    {
        $this->confirm($this->requestCode($email), $this->sentCode(), ['email' => $email]);
        self::assertResponseStatusCodeSame(204);
    }

    private function requestCode(string $email = self::BILLING['email']): string
    {
        $this->client->jsonRequest('POST', '/email-confirmations', ['email' => $email]);
        self::assertResponseStatusCodeSame(201);
        $id = $this->body()['id'];
        self::assertIsString($id);

        return $id;
    }

    /** @param array<string, string> $change */
    private function confirm(string $id, string $code, array $change = []): void
    {
        $this->client->jsonRequest('POST', '/email-confirmations/' . $id, ['code' => $code, 'billing' => $change + self::BILLING]);
    }

    private function sentCode(): string
    {
        $code = $this->lastEmail()->getContext()['code'];
        self::assertIsString($code);
        self::assertMatchesRegularExpression('/^\d{6}$/', $code);

        return $code;
    }

    private static function token(TemplatedEmail $email): string
    {
        $url = $email->getContext()['url'];
        self::assertIsString($url);
        self::assertStringStartsWith('https://phpstan.org/sponsor/manage#', $url);

        return explode('#', $url)[1];
    }

    private function lastEmail(): TemplatedEmail
    {
        $email = array_last($this->mailer->emails);
        self::assertInstanceOf(TemplatedEmail::class, $email);

        return $email;
    }

    /** @return array<mixed> */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $this->body();
    }

    /** @return array<mixed> */
    private function body(): array
    {
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }

    /** @return list<mixed> */
    private static function events(): array
    {
        return self::connection()->fetchFirstColumn('SELECT event_name FROM event_store ORDER BY event_name');
    }

    private static function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}

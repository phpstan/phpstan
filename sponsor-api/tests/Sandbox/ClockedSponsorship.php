<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\SponsorId;
use App\Sponsorship\Plan;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Stripe\StripeCatalog;
use App\Stripe\StripeSignupClient;
use App\Tests\TestAccount;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use PHPUnit\Framework\Assert;
use Stripe\Invoice;
use Stripe\StripeClient;
use Stripe\Subscription;
use Stripe\WebhookSignature;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;

/** A sponsorship paid by card whose time is moved by a Stripe test clock. The webhooks are sent by the test. */
final readonly class ClockedSponsorship
{
    private function __construct(
        private KernelBrowser $client,
        private StripeClient $stripe,
        private string $clockId,
        private string $customerId,
        private string $subscriptionId,
        public Invoice $firstInvoice,
    )
    {
    }

    /** The only sponsorship in the database, of a sponsor from Czechia who is signed in for two months. */
    public static function startAlone(
        KernelBrowser $client,
        StripeClient $stripe,
        StripeSignupClient $signups,
        RepositoryManager $repositories,
        Transaction $transaction,
        PersonalDataRepository $personalData,
        Connection $connection,
        Plan $plan,
    ): self
    {
        foreach (['event_store', 'personal_data', 'portal_sponsorship', 'account', 'cache_items'] as $table) {
            $connection->executeStatement('DELETE FROM ' . $table);
        }

        $account = TestAccount::create(
            $repositories,
            $transaction,
            $personalData,
            new BillingDetails('Test', 'test@example.com', 'Street 1', 'City', '11000', 'CZ', null),
            new DateTimeImmutable('+1 month'),
        );
        $client->getCookieJar()->set($account->session);

        return self::start($client, $stripe, $signups, $repositories, $transaction, $account->id, $plan, VatTreatment::Czech);
    }

    public static function start(
        KernelBrowser $client,
        StripeClient $stripe,
        StripeSignupClient $signups,
        RepositoryManager $repositories,
        Transaction $transaction,
        SponsorId $sponsorId,
        Plan $plan,
        VatTreatment $treatment,
    ): self
    {
        $clock = $stripe->testHelpers->testClocks->create(['frozen_time' => time()]);
        $customer = $stripe->customers->create(['name' => 'Test', 'test_clock' => $clock->id]);
        $id = SponsorshipId::generate();
        [$subscriptionId, $clientSecret] = $signups->createSubscription($id, $customer->id, $plan, $treatment);
        $transaction->run(static function () use ($repositories, $sponsorId, $id, $plan, $subscriptionId): void {
            $sponsorship = Sponsorship::start($id, $sponsorId, $plan);
            $sponsorship->linkStripeSubscription($subscriptionId);
            $repositories->get(Sponsorship::class)->save($sponsorship);
        });
        $stripe->paymentIntents->confirm(explode('_secret_', $clientSecret)[0], [
            'payment_method' => 'pm_card_visa',
            'return_url' => 'https://phpstan.org/sponsor',
        ]);

        $self = new self($client, $stripe, $clock->id, $customer->id, $subscriptionId, self::invoicesOf($stripe, $subscriptionId)[0]);
        $self->send('invoice.paid', $self->firstInvoice);

        return $self;
    }

    /** Stripe moves a clock by two of the shortest billing periods at most. */
    public function moveTo(DateTimeImmutable $time): void
    {
        $clocks = $this->stripe->testHelpers->testClocks;
        do {
            $now = $clocks->retrieve($this->clockId)->frozen_time;
            $next = min($now + 59 * 86400, $time->getTimestamp());
            $clocks->advance($this->clockId, ['frozen_time' => $next]);
            while ($clocks->retrieve($this->clockId)->status !== 'ready') {
                sleep(1);
            }
        } while ($next < $time->getTimestamp());

        Clock::set(new MockClock($time));
    }

    public function payWith(string $testCard): void
    {
        $card = $this->stripe->paymentMethods->attach($testCard, ['customer' => $this->customerId]);
        $this->stripe->subscriptions->update($this->subscriptionId, ['default_payment_method' => $card->id]);
    }

    public function subscription(): Subscription
    {
        return $this->stripe->subscriptions->retrieve($this->subscriptionId);
    }

    /** @param array<string, string> $metadata */
    public function cancelAtPeriodEnd(bool $isCancelled, array $metadata = []): Subscription
    {
        return $this->stripe->subscriptions->update($this->subscriptionId, ['cancel_at_period_end' => $isCancelled, 'metadata' => $metadata]);
    }

    /** As the Dashboard does it by default: the difference is charged with the next invoice. */
    public function changeInDashboard(Plan $plan): Subscription
    {
        $item = $this->subscription()->items->first();
        Assert::assertNotNull($item);

        return $this->stripe->subscriptions->update($this->subscriptionId, [
            'items' => [['id' => $item->id] + StripeCatalog::item($plan)],
            'proration_behavior' => 'create_prorations',
        ]);
    }

    public function markAsPaid(Invoice $invoice): Invoice
    {
        return $this->stripe->invoices->pay($invoice->id, ['paid_out_of_band' => true]);
    }

    /** @return non-empty-list<Invoice> the newest first */
    public function invoices(): array
    {
        return self::invoicesOf($this->stripe, $this->subscriptionId);
    }

    public function send(string $type, Invoice | Subscription $object): void
    {
        $payload = json_encode(['object' => 'event', 'type' => $type, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $this->client->request('POST', '/stripe/webhook', server: [
            'HTTP_STRIPE_SIGNATURE' => WebhookSignature::generateSignatureHeader($payload, 'whsec_missing'),
        ], content: $payload);
        Assert::assertSame(204, $this->client->getResponse()->getStatusCode(), $type);
    }

    /** Stripe deletes the customer and the subscription with the clock. */
    public function delete(): void
    {
        $this->stripe->testHelpers->testClocks->delete($this->clockId);
    }

    /** @return non-empty-list<Invoice> */
    private static function invoicesOf(StripeClient $stripe, string $subscriptionId): array
    {
        $invoices = array_values($stripe->invoices->all(['subscription' => $subscriptionId])->data);
        Assert::assertNotSame([], $invoices);

        return $invoices;
    }
}

<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Looks at what the app did in the Fakturoid test account, does there what we would do by hand, and cleans up.
 *
 * @phpstan-type TransferJson array{id: int, document_type: string, related_id: ?int, number: string, subject_id: int, custom_id: ?string, status: string, subtotal: numeric-string, total: numeric-string, issued_on: string, tags: list<string>, lines: list<array{name: string}>}
 */
final readonly class FakturoidTestAccount
{
    private function __construct(private HttpClientInterface $client)
    {
    }

    public static function connect(): self
    {
        $options = ['headers' => ['Accept' => 'application/json', 'User-Agent' => 'PHPStan Sponsors (ondrej@mirtes.cz)']];
        $token = HttpClient::create($options)->request('POST', 'https://app.fakturoid.cz/api/v3/oauth/token', [
            'auth_basic' => [self::env('FAKTUROID_CLIENT_ID'), self::env('FAKTUROID_CLIENT_SECRET')],
            'json' => ['grant_type' => 'client_credentials'],
        ])->toArray()['access_token'];

        return new self(HttpClient::createForBaseUri(
            sprintf('https://app.fakturoid.cz/api/v3/accounts/%s/', self::env('FAKTUROID_ACCOUNT')),
            $options + ['auth_bearer' => $token],
        ));
    }

    /** @return list<array{id: int, document_type: string, subject_id: int, status: string, currency: string, total: numeric-string, number: string, tags: list<string>}> the invoices of a payment, which are deleted */
    public function takeInvoices(string $paymentId): array
    {
        /** @var list<array{id: int, document_type: string, subject_id: int, status: string, currency: string, total: numeric-string, number: string, tags: list<string>}> $invoices */
        $invoices = $this->client->request('GET', 'invoices.json', ['query' => ['custom_id' => $paymentId]])->toArray();
        foreach ($invoices as $invoice) {
            $this->client->request('DELETE', sprintf('invoices/%d.json', $invoice['id']))->getContent();
            // refused while the subject has another invoice
            $this->client->request('DELETE', sprintf('subjects/%d.json', $invoice['subject_id']))->getContent(false);
        }

        return $invoices;
    }

    /** An interrupted run may have left its generator behind, and the plan of the test account allows one. */
    public function deleteGenerators(): void
    {
        foreach ($this->get('recurring_generators.json') as $generator) {
            if (is_array($generator) && is_int($generator['id']) && is_string($generator['name']) && str_starts_with($generator['name'], 'PHPStan Sponsorship ')) {
                $this->deleteGenerator($generator['id']);
            }
        }
    }

    /** @return list<mixed> */
    public function generatorIds(): array
    {
        return array_column($this->get('recurring_generators.json'), 'id');
    }

    public function deleteGenerator(int $id): void
    {
        $this->client->request('DELETE', sprintf('recurring_generators/%d.json', $id))->getContent();
    }

    /** @return array<mixed> */
    public function generator(int $id): array
    {
        return $this->get(sprintf('recurring_generators/%d.json', $id));
    }

    /** @return list<TransferJson> of our test sponsors, the oldest first */
    public function proformas(string $sponsorshipId): array
    {
        return array_values(array_filter($this->documents($sponsorshipId), static fn (array $document) => $document['document_type'] === 'proforma'));
    }

    /** @return list<TransferJson> what Fakturoid issued for the paid ones, the oldest first */
    public function invoices(string $sponsorshipId): array
    {
        return array_values(array_filter($this->documents($sponsorshipId), static fn (array $document) => $document['document_type'] !== 'proforma'));
    }

    /** @return list<TransferJson> */
    private function documents(string $sponsorshipId): array
    {
        $documents = [];
        for ($page = 1; $page === 1 || count($found) === 40; $page++) {
            /** @var list<TransferJson> $found */
            $found = $this->get('invoices.json?page=' . $page);
            $documents = [...$documents, ...$found];
        }

        $documents = array_filter($documents, static fn (array $document) => str_starts_with($document['custom_id'] ?? '', $sponsorshipId));
        usort($documents, static fn (array $a, array $b) => $a['id'] <=> $b['id']);

        return $documents;
    }

    public function deleteInvoice(int $id): void
    {
        $this->client->request('DELETE', sprintf('invoices/%d.json', $id))->getContent();
    }

    public function deleteTransfers(string $sponsorshipId): void
    {
        // the invoice holds its proforma, which can be deleted only after it
        foreach (array_reverse($this->documents($sponsorshipId)) as $document) {
            $this->deleteInvoice($document['id']);
            // refused while the subject has another invoice
            $this->client->request('DELETE', sprintf('subjects/%d.json', $document['subject_id']))->getContent(false);
        }
    }

    /** @param array<string, mixed> $body */
    public function createInvoice(array $body): void
    {
        $this->client->request('POST', 'invoices.json', ['json' => $body])->getContent();
    }

    /** @param array<string, mixed> $body */
    public function changeInvoice(int $id, array $body): void
    {
        $this->client->request('PATCH', sprintf('invoices/%d.json', $id), ['json' => $body])->getContent();
    }

    public function payInvoice(int $id, string $paidOn): void
    {
        $this->client->request('POST', sprintf('invoices/%d/payments.json', $id), ['json' => ['paid_on' => $paidOn]])->getContent();
    }

    /** @return array<mixed> */
    private function get(string $path): array
    {
        return $this->client->request('GET', $path)->toArray();
    }

    private static function env(string $name): string
    {
        $value = getenv($name);

        return is_string($value) ? $value : throw new RuntimeException($name . ' is not set.');
    }
}

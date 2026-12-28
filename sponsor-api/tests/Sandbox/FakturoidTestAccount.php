<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Looks at what the app did in the Fakturoid test account, and cleans up. */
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

    /** @return list<array{id: int, subject_id: int, status: string, currency: string, total: numeric-string, number: string, tags: list<string>}> the invoices of a payment, which are deleted */
    public function takeInvoices(string $paymentId): array
    {
        /** @var list<array{id: int, subject_id: int, status: string, currency: string, total: numeric-string, number: string, tags: list<string>}> $invoices */
        $invoices = $this->client->request('GET', 'invoices.json', ['query' => ['custom_id' => $paymentId]])->toArray();
        foreach ($invoices as $invoice) {
            $this->client->request('DELETE', sprintf('invoices/%d.json', $invoice['id']))->getContent();
            // refused while the subject has another invoice
            $this->client->request('DELETE', sprintf('subjects/%d.json', $invoice['subject_id']))->getContent(false);
        }

        return $invoices;
    }

    private static function env(string $name): string
    {
        $value = getenv($name);

        return is_string($value) ? $value : throw new RuntimeException($name . ' is not set.');
    }
}

<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Payment\PaymentId;
use App\Sponsor\SponsorId;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Subjects and invoices carry our ID as custom_id, by which an earlier attempt that died halfway is found.
 *
 * Fakturoid refuses a second subject with the same custom_id, but not a second invoice.
 */
final readonly class FakturoidClient
{
    private const int PDF_ATTEMPTS = 10;

    public function __construct(
        private HttpClientInterface $fakturoidClient,
        private CacheInterface $cache,
        #[Autowire(env: 'FAKTUROID_ACCOUNT')]
        private string $account,
        #[Autowire(env: 'FAKTUROID_CLIENT_ID')]
        private string $clientId,
        #[Autowire(env: 'FAKTUROID_CLIENT_SECRET')]
        private string $clientSecret,
    )
    {
    }

    /**
     * @param array<string, string|null> $body
     * @return int the ID of the subject
     */
    public function saveSubject(SponsorId $sponsorId, array $body): int
    {
        /** @var list<array{id: int}> $subjects */
        $subjects = $this->request('GET', 'subjects.json', ['query' => ['custom_id' => $sponsorId->toString()]])->toArray();
        /** @var array{id: int} $subject */
        $subject = $subjects === []
            ? $this->request('POST', 'subjects.json', ['json' => $body])->toArray()
            : $this->request('PATCH', sprintf('subjects/%d.json', $subjects[0]['id']), ['json' => $body])->toArray();

        return $subject['id'];
    }

    public function findInvoice(PaymentId $paymentId): ?FakturoidInvoice
    {
        /** @var list<array{id: int, number: string}> $invoices */
        $invoices = $this->request('GET', 'invoices.json', ['query' => ['custom_id' => $paymentId->toString()]])->toArray();

        return $invoices === [] ? null : new FakturoidInvoice($invoices[0]['id'], $invoices[0]['number']);
    }

    /** @param array<string, mixed> $body */
    public function createInvoice(array $body): FakturoidInvoice
    {
        /** @var array{id: int, number: string} $invoice */
        $invoice = $this->request('POST', 'invoices.json', ['json' => $body])->toArray();

        return new FakturoidInvoice($invoice['id'], $invoice['number']);
    }

    public function settleInvoice(int $id, string $paidOn): void
    {
        /** @var array{status: string} $invoice */
        $invoice = $this->request('GET', sprintf('invoices/%d.json', $id))->toArray();
        if ($invoice['status'] !== 'paid') {
            $this->request('POST', sprintf('invoices/%d/payments.json', $id), ['json' => ['paid_on' => $paidOn]]);
        }
    }

    /** Fakturoid answers 204 for the few seconds in which it renders the PDF. */
    public function downloadPdf(int $id): string
    {
        for ($attempt = 1; $attempt <= self::PDF_ATTEMPTS; $attempt++) {
            $response = $this->request('GET', sprintf('invoices/%d/download.pdf', $id));
            if ($response->getStatusCode() === 200) {
                return $response->getContent();
            }

            sleep(2);
        }

        throw new FakturoidRequestFailed(sprintf('The PDF of invoice %d is not ready.', $id));
    }

    /** @param array<string, mixed> $options */
    private function request(string $method, string $path, array $options = []): ResponseInterface
    {
        $response = $this->fakturoidClient->request($method, sprintf('accounts/%s/%s', $this->account, $path), $options + ['auth_bearer' => $this->token()]);
        if ($response->getStatusCode() >= 400) {
            throw new FakturoidRequestFailed(sprintf('%s %s: %d %s', $method, $path, $response->getStatusCode(), $response->getContent(false)));
        }

        return $response;
    }

    private function token(): string
    {
        return $this->cache->get('fakturoid_token', function (ItemInterface $item): string {
            /** @var array{access_token: string, expires_in: int} $token */
            $token = $this->fakturoidClient->request('POST', 'oauth/token', [
                'auth_basic' => [$this->clientId, $this->clientSecret],
                'json' => ['grant_type' => 'client_credentials'],
            ])->toArray();
            $item->expiresAfter($token['expires_in'] - 60);

            return $token['access_token'];
        });
    }
}

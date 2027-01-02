<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Sponsor\SponsorId;
use App\Sponsorship\SponsorshipId;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * @phpstan-import-type Json from TransferInvoice
 *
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

    /** @param string $customId of the payment, or of the refund or the dispute that a credit note is for */
    public function findInvoice(string $customId): ?FakturoidInvoice
    {
        /** @var list<array{id: int, number: string}> $invoices */
        $invoices = $this->request('GET', 'invoices.json', ['query' => ['custom_id' => $customId]])->toArray();

        return $invoices === [] ? null : new FakturoidInvoice($invoices[0]['id'], $invoices[0]['number']);
    }

    /** @param array<string, mixed> $body */
    public function createInvoice(array $body): FakturoidInvoice
    {
        /** @var array{id: int, number: string} $invoice */
        $invoice = $this->request('POST', 'invoices.json', ['json' => $body])->toArray();

        return new FakturoidInvoice($invoice['id'], $invoice['number']);
    }

    /** @return list<TransferInvoice> of a sponsorship paid by bank transfer, the oldest first */
    public function transferInvoices(SponsorId $sponsorId, SponsorshipId $sponsorshipId): array
    {
        /** @var list<array{id: int}> $subjects */
        $subjects = $this->request('GET', 'subjects.json', ['query' => ['custom_id' => $sponsorId->toString()]])->toArray();
        if ($subjects === []) {
            return [];
        }

        // Fakturoid returns the latest 40, so what is missing was settled years ago
        /** @var list<Json> $documents */
        $documents = $this->request('GET', 'invoices.json', ['query' => ['subject_id' => $subjects[0]['id']]])->toArray();

        return TransferInvoice::listFromFakturoid($documents, $sponsorshipId);
    }

    /** @return ?FakturoidGenerator null when we deleted it there */
    public function findGenerator(int $id): ?FakturoidGenerator
    {
        $response = $this->send('GET', sprintf('recurring_generators/%d.json', $id));

        return $response->getStatusCode() === 404 ? null : self::generator($this->assertAccepted($response)->toArray());
    }

    /**
     * Creates it unless an earlier attempt that died halfway did.
     *
     * @param array<string, mixed> $body
     */
    public function createGenerator(SponsorshipId $sponsorshipId, int $subjectId, array $body): FakturoidGenerator
    {
        // Fakturoid ignores a custom_id here
        $generators = $this->request('GET', 'recurring_generators.json', ['query' => ['subject_id' => $subjectId]])->toArray();
        $generator = array_find($generators, static fn (mixed $generator) => is_array($generator) && $generator['custom_id'] === $sponsorshipId->toString());

        return self::generator(is_array($generator) ? $generator : $this->request('POST', 'recurring_generators.json', ['json' => $body])->toArray());
    }

    /** @param array<string, mixed> $body */
    public function updateGenerator(int $id, array $body): void
    {
        $this->request('PATCH', sprintf('recurring_generators/%d.json', $id), ['json' => $body]);
    }

    /** Must not repeat what it already is. Fakturoid keeps the day of the next invoice. */
    public function switchGenerator(int $id, bool $isActive): void
    {
        $this->request('PATCH', sprintf('recurring_generators/%d/%s.json', $id, $isActive ? 'activate' : 'pause'));
    }

    /** Its invoices stay. */
    public function deleteGenerator(int $id): void
    {
        $this->request('DELETE', sprintf('recurring_generators/%d.json', $id));
    }

    /** Refused when it has been paid in the meantime. */
    public function cancelProforma(int $id): void
    {
        $this->request('POST', sprintf('invoices/%d/fire.json', $id), ['query' => ['event' => 'cancel']]);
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
        return $this->assertAccepted($this->send($method, $path, $options));
    }

    /** @param array<string, mixed> $options */
    private function send(string $method, string $path, array $options = []): ResponseInterface
    {
        return $this->fakturoidClient->request($method, sprintf('accounts/%s/%s', $this->account, $path), $options + ['auth_bearer' => $this->token()]);
    }

    private function assertAccepted(ResponseInterface $response): ResponseInterface
    {
        if ($response->getStatusCode() >= 400) {
            /** @var string $url */
            $url = $response->getInfo('url');

            throw new FakturoidRequestFailed(sprintf('%s: %d %s', $url, $response->getStatusCode(), $response->getContent(false)));
        }

        return $response;
    }

    /** @param array<mixed> $json */
    private static function generator(array $json): FakturoidGenerator
    {
        /** @var array{id: int, tags: list<string>, lines: array{array{id: int}}, subtotal: numeric-string, active: bool} $json */
        return new FakturoidGenerator($json['id'], $json['lines'][0]['id'], (int) round($json['subtotal'] * 100), $json['tags'], $json['active']);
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

<?php declare(strict_types = 1);

namespace App\Tests;

use OpenSSLAsymmetricKey;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

/** Answers for Amp and Athena. Everything else goes to DynamoDB Local. */
final class FakeHttpClient implements HttpClientInterface
{
    /** @var array<string, array<mixed>> by the operation of Athena */
    public static array $athena = [];

    private static ?OpenSSLAsymmetricKey $key = null;

    /** @param array<mixed> $options */
    public function __construct(private HttpClientInterface $client, private array $options = [])
    {
    }

    /** @param array<mixed> $claims */
    public static function token(array $claims, ?OpenSSLAsymmetricKey $key = null): string
    {
        $content = self::encode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'test'])) . '.' . self::encode((string) json_encode($claims));
        openssl_sign($content, $signature, $key ?? self::key(), OPENSSL_ALGO_SHA256);

        return $content . '.' . self::encode(is_string($signature) ? $signature : '');
    }

    public static function newKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        return $key === false ? throw new RuntimeException('No key.') : $key;
    }

    /** @param array<mixed> $options */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $base = $options['base_uri'] ?? $this->options['base_uri'] ?? '';
        $address = (is_string($base) ? $base : '') . $url;
        if (str_contains($address, 'https://ampcode.com/')) {
            return new MockHttpClient(self::amp($address))->request('GET', 'https://ampcode.com/');
        }

        $headers = is_array($options['headers'] ?? null) ? array_change_key_case($options['headers']) : [];
        $target = $headers['x-amz-target'] ?? '';
        if (is_string($target) && str_starts_with($target, 'AmazonAthena.')) {
            $answer = self::$athena[substr($target, strlen('AmazonAthena.'))] ?? throw new RuntimeException($target . ' has no answer.');

            return new MockHttpClient(new JsonMockResponse($answer, ['http_code' => isset($answer['__type']) ? 400 : 200]))->request($method, $url);
        }

        return $this->client->request($method, $url, $options);
    }

    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return ($responses instanceof MockResponse ? new MockHttpClient() : $this->client)->stream($responses, $timeout);
    }

    /** @param array<mixed> $options */
    public function withOptions(array $options): static
    {
        return new self($this->client->withOptions($options), $options + $this->options);
    }

    private static function amp(string $address): JsonMockResponse
    {
        if (str_ends_with($address, '/.well-known/openid-configuration')) {
            return new JsonMockResponse([
                'issuer' => 'https://ampcode.com/api/workload-identity',
                'jwks_uri' => 'https://ampcode.com/api/workload-identity/jwks.json',
            ]);
        }

        $details = openssl_pkey_get_details(self::key());
        $rsa = is_array($details) && is_array($details['rsa'] ?? null) ? $details['rsa'] : [];

        return new JsonMockResponse(['keys' => [[
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'kid' => 'test',
            'n' => self::encode(is_string($rsa['n'] ?? null) ? $rsa['n'] : ''),
            'e' => self::encode(is_string($rsa['e'] ?? null) ? $rsa['e'] : ''),
        ]]]);
    }

    private static function key(): OpenSSLAsymmetricKey
    {
        return self::$key ??= self::newKey();
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}

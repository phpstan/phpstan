<?php declare(strict_types = 1);

namespace App\Sponsor;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Guesses the country to preselect, with the same service as account.phpstan.com. */
final readonly class CountryClient
{
    public function __construct(private HttpClientInterface $httpClient, private LoggerInterface $logger)
    {
    }

    public function guess(string $ip): ?string
    {
        try {
            $reply = $this->httpClient->request('GET', 'https://ip2c.org/', [
                'query' => ['ip' => $ip],
                'timeout' => 2,
                'max_duration' => 2,
            ])->getContent();
        } catch (ExceptionInterface $e) {
            $this->logger->warning('ip2c.org did not answer.', ['exception' => $e]);

            return null;
        }

        // 1;CZ;CZE;Czechia
        return preg_match('/^1;([A-Z]{2});/', $reply, $matches) === 1 ? $matches[1] : null;
    }
}

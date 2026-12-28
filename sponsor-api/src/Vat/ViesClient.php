<?php declare(strict_types = 1);

namespace App\Vat;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class ViesClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        #[Autowire(param: 'app.vies_url')]
        private string $url,
        #[Autowire(param: 'app.vat_id')]
        private string $ownVatId,
    )
    {
    }

    public function check(VatId $vatId): ViesResult
    {
        try {
            $reply = $this->httpClient->request('POST', $this->url, [
                'json' => [
                    'countryCode' => $vatId->prefix,
                    'vatNumber' => $vatId->number,
                    // with our own VAT ID as the requester, VIES answers with a consultation number
                    'requesterMemberStateCode' => substr($this->ownVatId, 0, 2),
                    'requesterNumber' => substr($this->ownVatId, 2),
                ],
                'timeout' => 10,
                'max_duration' => 15,
            ])->toArray(false);
        } catch (ExceptionInterface $e) {
            $this->logger->warning('VIES did not answer.', ['exception' => $e]);

            return ViesResult::unavailable();
        }

        $result = ViesResult::fromReply($reply);
        if ($result->answer === ViesAnswer::Unavailable) {
            $this->logger->warning('VIES answered with an error.', ['reply' => $reply]);
        }

        return $result;
    }
}

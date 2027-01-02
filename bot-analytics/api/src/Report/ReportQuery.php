<?php declare(strict_types = 1);

namespace App\Report;

use App\Traffic\Audience;
use App\Traffic\Bot;
use App\Traffic\Comparison;
use App\Traffic\RequestedFormat;
use App\Traffic\TrafficFilter;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Both days are included and in UTC. */
final readonly class ReportQuery
{
    private const int MAX_DAYS = 731;

    public function __construct(
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d', DateTimeNormalizer::TIMEZONE_KEY => 'UTC'])]
        public DateTimeImmutable $from,
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d', DateTimeNormalizer::TIMEZONE_KEY => 'UTC'])]
        public DateTimeImmutable $to,
        public Comparison $compare = Comparison::PreviousPeriod,
        public ?Audience $audience = null,
        public ?Bot $bot = null,
        public ?string $page = null,
        public ?string $referrer = null,
        public ?string $country = null,
        public ?RequestedFormat $format = null,
    ) {
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if ($this->from > $this->to) {
            $context->buildViolation('The first day must not be after the last one.')->atPath('from')->addViolation();
        } elseif ($this->from->diff($this->to)->days >= self::MAX_DAYS) {
            $context->buildViolation('The period can have at most {{ days }} days.')
                ->setParameter('{{ days }}', (string) self::MAX_DAYS)
                ->atPath('from')
                ->addViolation();
        }
    }

    public function filter(): TrafficFilter
    {
        return new TrafficFilter($this->audience, $this->bot, $this->page, $this->referrer, $this->country, $this->format);
    }
}

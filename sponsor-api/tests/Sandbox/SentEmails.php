<?php declare(strict_types = 1);

namespace App\Tests\Sandbox;

use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/** The subjects of what the test has sent so far. */
final readonly class SentEmails
{
    private const string TEAM = 'sponsor@phpstan.org';

    /**
     * @param array<RawMessage> $messages
     * @return list<string>
     */
    public static function toSponsor(array $messages): array
    {
        return self::subjects($messages, false);
    }

    /**
     * @param array<RawMessage> $messages
     * @return list<string>
     */
    public static function toUs(array $messages): array
    {
        return self::subjects($messages, true);
    }

    /**
     * @param array<RawMessage> $messages
     * @return list<string>
     */
    private static function subjects(array $messages, bool $toUs): array
    {
        $subjects = [];
        foreach ($messages as $message) {
            if ($message instanceof Email && ($message->getTo()[0]->getAddress() === self::TEAM) === $toUs) {
                $subjects[] = (string) $message->getSubject();
            }
        }

        return $subjects;
    }
}

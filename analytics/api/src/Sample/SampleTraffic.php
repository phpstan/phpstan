<?php declare(strict_types = 1);

namespace App\Sample;

use App\Traffic\Audience;
use App\Traffic\Bot;
use App\Traffic\RequestedFormat;
use DateTimeImmutable;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/** Invents the requests of one day. The pages exist, the numbers are not based on any measurement. */
final readonly class SampleTraffic
{
    private const int PEOPLE = 9000;
    private const array BOTS = [
        'ChatGPT-User' => 1250,
        'Claude-User' => 980,
        'Perplexity-User' => 140,
        'Google-Agent' => 90,
        'GoogleAgent-URLContext' => 60,
        'MistralAI-User' => 25,
        'meta-externalfetcher' => 20,
        'Amzn-User' => 10,
        'markdown-browser' => 210,
        'OAI-SearchBot' => 520,
        'Claude-SearchBot' => 210,
        'PerplexityBot' => 180,
        'GPTBot' => 640,
        'ClaudeBot' => 720,
        'CCBot' => 60,
        'meta-externalagent' => 380,
        'Amazonbot' => 290,
        'Bytespider' => 150,
        'Googlebot' => 1100,
        'bingbot' => 640,
        'Applebot' => 130,
        'YandexBot' => 160,
        'AhrefsBot' => 210,
        'SemrushBot' => 170,
        'other-bots' => 260,
        'scripts' => 430,
    ];

    private const array PAGES_OF_PEOPLE = [
        '/' => 20,
        '/try' => 22,
        '/user-guide/getting-started' => 16,
        '/user-guide/rule-levels' => 12,
        '/writing-php-code/phpdoc-types' => 14,
        '/writing-php-code/phpdocs-basics' => 8,
        '/config-reference' => 9,
        '/user-guide/ignoring-errors' => 9,
        '/user-guide/baseline' => 7,
        '/user-guide/extension-library' => 4,
        '/user-guide/discovering-symbols' => 3,
        '/user-guide/command-line-usage' => 3,
        '/blog/generics-in-php-using-phpdocs' => 4,
        '/blog/generics-by-examples' => 3,
        '/blog/phpstan-2-0-released-level-10-elephpants' => 2,
        '/blog/solving-phpstan-no-value-type-specified-in-iterable-type' => 4,
        '/blog/how-phpstan-got-up-to-59-faster-with-a-native-extension' => 3,
        '/error-identifiers' => 2,
        '/error-identifiers/argument.type' => 3,
        '/error-identifiers/missingType.iterableValue' => 3,
        '/error-identifiers/method.notFound' => 1,
        '/merch' => 1,
    ];
    private const array PAGES_OF_AGENTS = [
        '/writing-php-code/phpdoc-types' => 18,
        '/config-reference' => 12,
        '/user-guide/ignoring-errors' => 10,
        '/user-guide/rule-levels' => 8,
        '/user-guide/baseline' => 7,
        '/user-guide/getting-started' => 5,
        '/llms.txt' => 7,
        '/developing-extensions/rules' => 5,
        '/developing-extensions/dynamic-return-type-extensions' => 4,
        '/developing-extensions/type-system' => 4,
        '/error-identifiers/argument.type' => 9,
        '/error-identifiers/missingType.iterableValue' => 8,
        '/error-identifiers/missingType.generics' => 6,
        '/error-identifiers/return.type' => 6,
        '/error-identifiers/method.notFound' => 5,
        '/error-identifiers/property.notFound' => 4,
        '/error-identifiers/function.alreadyNarrowedType' => 4,
        '/error-identifiers/offsetAccess.notFound' => 4,
        '/blog/solving-phpstan-no-value-type-specified-in-iterable-type' => 3,
        '/blog/generics-in-php-using-phpdocs' => 3,
        '/' => 3,
    ];
    private const array PAGES_OF_CRAWLERS = [
        '/' => 4,
        '/try' => 2,
        '/llms.txt' => 2,
        '/config-reference' => 2,
        '/user-guide/getting-started' => 2,
        '/user-guide/rule-levels' => 2,
        '/user-guide/extension-library' => 2,
        '/writing-php-code/phpdoc-types' => 2,
        '/developing-extensions/rules' => 2,
        '/developing-extensions/core-concepts' => 2,
        '/error-identifiers' => 2,
        '/error-identifiers/argument.type' => 1,
        '/error-identifiers/argument.byRef' => 1,
        '/error-identifiers/deadCode.unreachable' => 1,
        '/error-identifiers/enum.duplicate' => 1,
        '/error-identifiers/method.notFound' => 1,
        '/error-identifiers/return.type' => 1,
        '/blog/phpstan-0-12-released' => 1,
        '/blog/generics-by-examples' => 1,
        '/blog/phpstan-1-0-released' => 1,
    ];
    /** Agents guess addresses, crawlers remember old ones. */
    private const array MISSING_PAGES = [
        '/docs/rule-levels' => 5,
        '/user-guide/levels' => 4,
        '/llms-full.txt' => 6,
        '/user-guide/configuration' => 5,
        '/error-identifiers/argument.types' => 3,
        '/user-guide/phpdoc-types' => 4,
        '/docs/config' => 2,
        '/wp-login.php' => 2,
    ];

    /** An empty referrer is a direct visit or an unknown one. */
    private const array REFERRERS = [
        '' => 46,
        'www.google.com' => 27,
        'github.com' => 9,
        'chatgpt.com' => 6,
        'claude.ai' => 2,
        'www.perplexity.ai' => 1,
        'gemini.google.com' => 1,
        'www.bing.com' => 3,
        'duckduckgo.com' => 3,
        'stackoverflow.com' => 2,
        'packagist.org' => 1,
        'symfony.com' => 1,
        'www.reddit.com' => 1,
    ];

    private const array COUNTRIES_OF_PEOPLE = [
        'US' => 14, 'DE' => 15, 'FR' => 12, 'CZ' => 7, 'GB' => 8, 'NL' => 7, 'PL' => 6, 'IT' => 4, 'ES' => 4, 'UA' => 4,
        'BR' => 4, 'IN' => 4, 'CA' => 3, 'JP' => 3, 'AT' => 2, 'CH' => 2, 'BE' => 2, 'SE' => 2, 'RO' => 2, 'VN' => 1,
    ];
    private const array COUNTRIES_OF_BOTS = ['US' => 82, 'IE' => 5, 'SG' => 4, 'DE' => 4, 'FR' => 3, 'RU' => 2];

    /** @return iterable<SampleRequests> */
    public function on(DateTimeImmutable $day): iterable
    {
        $random = new Randomizer(new Xoshiro256StarStar(crc32($day->format('Y-m-d'))));
        $years = ((int) $day->format('U') - 1_798_761_600) / (365 * 86_400); // since 2027-01-01
        $isWeekend = $day->format('N') >= 6;

        yield from $this->generate($day, $random, null, self::PEOPLE * 1.08 ** $years * ($isWeekend ? 0.4 : 1) * self::holidays($day));

        foreach (self::BOTS as $name => $daily) {
            $bot = Bot::from($name);
            $volume = $daily * $random->getFloat(0.85, 1.15) * match ($bot->audience()) {
                // people ask them, so they follow the work week as well
                Audience::AiAgents => 3.5 ** $years * ($isWeekend ? 0.55 : 1) * self::holidays($day),
                Audience::AiSearch => 2.2 ** $years,
                // crawls come in waves
                Audience::AiTraining => 1.5 ** $years * ($random->getInt(1, 12) === 1 ? 3.5 : 1),
                default => 1.05 ** $years,
            };
            yield from $this->generate($day, $random, $bot, $volume);
        }
    }

    /** @return iterable<SampleRequests> */
    private function generate(DateTimeImmutable $day, Randomizer $random, ?Bot $bot, float $volume): iterable
    {
        $audience = $bot?->audience() ?? Audience::People;
        $isWorkHours = $audience === Audience::People || $audience === Audience::AiAgents;
        $pages = match ($audience) {
            Audience::People => self::PAGES_OF_PEOPLE,
            Audience::AiAgents => self::PAGES_OF_AGENTS,
            default => self::PAGES_OF_CRAWLERS,
        };
        // coding agents fetch pages from the computer of their user
        $countries = $bot === null || $bot === Bot::ClaudeUser || $bot === Bot::MarkdownBrowser ? self::COUNTRIES_OF_PEOPLE : self::COUNTRIES_OF_BOTS;
        $missing = match ($audience) {
            Audience::People => 0.01,
            Audience::AiAgents => 0.07,
            default => 0.03,
        };
        $markdown = match ($bot) {
            Bot::ClaudeUser => 0.8,
            Bot::MarkdownBrowser => 1.0,
            default => 0.0,
        };

        $groups = max(1, (int) ($volume / ($bot === null ? 40 : 20)));
        for ($i = 0; $i < $groups; $i++) {
            $isMissing = $random->nextFloat() < $missing;
            $hour = $isWorkHours && $random->nextFloat() < 0.75 ? $random->getInt(7, 17) : $random->getInt(0, 23);

            yield new SampleRequests(
                $day->setTime($hour, 0),
                $bot,
                self::pick($random, $isMissing ? self::MISSING_PAGES : $pages),
                $isMissing,
                $bot === null ? self::pick($random, self::REFERRERS) : '',
                self::pick($random, $countries),
                $random->nextFloat() < $markdown ? RequestedFormat::Markdown : RequestedFormat::Html,
                max(1, (int) round($volume / $groups * $random->getFloat(0.4, 1.6))),
            );
        }
    }

    private static function holidays(DateTimeImmutable $day): float
    {
        return in_array($day->format('m-d'), ['12-24', '12-25', '12-26', '12-31', '01-01'], true) ? 0.45 : 1;
    }

    /** @param non-empty-array<string, int> $weights */
    private static function pick(Randomizer $random, array $weights): string
    {
        $position = $random->getInt(1, array_sum($weights));
        foreach ($weights as $value => $weight) {
            $position -= $weight;
            if ($position <= 0) {
                return $value;
            }
        }

        return array_key_first($weights);
    }
}

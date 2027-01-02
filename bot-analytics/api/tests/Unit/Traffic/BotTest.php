<?php declare(strict_types = 1);

namespace App\Tests\Unit\Traffic;

use App\Traffic\Audience;
use App\Traffic\Bot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bot::class)]
final class BotTest extends TestCase
{
    #[DataProvider('bots')]
    public function testDescribesEveryBot(Bot $bot, Audience $audience, ?string $operator, string $label): void
    {
        self::assertSame($audience, $bot->audience());
        self::assertSame($operator, $bot->operator());
        self::assertSame($label, $bot->label());
    }

    /** @return iterable<string, array{Bot, Audience, ?string, string}> */
    public static function bots(): iterable
    {
        $bots = [
            [Bot::ChatGptUser, Audience::AiAgents, 'OpenAI', 'ChatGPT-User'],
            [Bot::ClaudeUser, Audience::AiAgents, 'Anthropic', 'Claude-User'],
            [Bot::PerplexityUser, Audience::AiAgents, 'Perplexity', 'Perplexity-User'],
            [Bot::GoogleAgent, Audience::AiAgents, 'Google', 'Google-Agent'],
            [Bot::GoogleUrlContext, Audience::AiAgents, 'Google', 'GoogleAgent-URLContext'],
            [Bot::MistralUser, Audience::AiAgents, 'Mistral AI', 'MistralAI-User'],
            [Bot::MetaFetcher, Audience::AiAgents, 'Meta', 'meta-externalfetcher'],
            [Bot::AmazonUser, Audience::AiAgents, 'Amazon', 'Amzn-User'],
            [Bot::MarkdownBrowser, Audience::AiAgents, null, 'Coding agents posing as Chrome'],
            [Bot::OpenAiSearch, Audience::AiSearch, 'OpenAI', 'OAI-SearchBot'],
            [Bot::ClaudeSearch, Audience::AiSearch, 'Anthropic', 'Claude-SearchBot'],
            [Bot::Perplexity, Audience::AiSearch, 'Perplexity', 'PerplexityBot'],
            [Bot::Gpt, Audience::AiTraining, 'OpenAI', 'GPTBot'],
            [Bot::Claude, Audience::AiTraining, 'Anthropic', 'ClaudeBot'],
            [Bot::CommonCrawl, Audience::AiTraining, 'Common Crawl', 'CCBot'],
            [Bot::Meta, Audience::AiTraining, 'Meta', 'meta-externalagent'],
            [Bot::Amazon, Audience::AiTraining, 'Amazon', 'Amazonbot'],
            [Bot::Bytespider, Audience::AiTraining, 'ByteDance', 'Bytespider'],
            [Bot::Google, Audience::OtherBots, 'Google', 'Googlebot'],
            [Bot::Bing, Audience::OtherBots, 'Microsoft', 'bingbot'],
            [Bot::Apple, Audience::OtherBots, 'Apple', 'Applebot'],
            [Bot::Yandex, Audience::OtherBots, 'Yandex', 'YandexBot'],
            [Bot::Ahrefs, Audience::OtherBots, 'Ahrefs', 'AhrefsBot'],
            [Bot::Semrush, Audience::OtherBots, 'Semrush', 'SemrushBot'],
            [Bot::Other, Audience::OtherBots, null, 'Other declared bots'],
            [Bot::Scripts, Audience::Scripts, null, 'curl, libraries and unknown clients'],
        ];
        foreach ($bots as $bot) {
            yield $bot[0]->value => $bot;
        }
    }
}

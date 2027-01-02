<?php declare(strict_types = 1);

namespace App\Traffic;

/** The value is what the User-Agent contains, except for the last three, which stand for more clients. */
enum Bot: string
{
    case ChatGptUser = 'ChatGPT-User';
    case ClaudeUser = 'Claude-User';
    case PerplexityUser = 'Perplexity-User';
    case GoogleAgent = 'Google-Agent';
    case GoogleUrlContext = 'GoogleAgent-URLContext';
    case MistralUser = 'MistralAI-User';
    case MetaFetcher = 'meta-externalfetcher';
    case AmazonUser = 'Amzn-User';

    case OpenAiSearch = 'OAI-SearchBot';
    case ClaudeSearch = 'Claude-SearchBot';
    case Perplexity = 'PerplexityBot';

    case Gpt = 'GPTBot';
    case Claude = 'ClaudeBot';
    case CommonCrawl = 'CCBot';
    case Meta = 'meta-externalagent';
    case Amazon = 'Amazonbot';
    case Bytespider = 'Bytespider';

    case Google = 'Googlebot';
    case Bing = 'bingbot';
    case Apple = 'Applebot';
    case Yandex = 'YandexBot';
    case Ahrefs = 'AhrefsBot';
    case Semrush = 'SemrushBot';

    /** A browser does not ask for Markdown, but OpenCode and Cursor do so with the User-Agent of Chrome. */
    case MarkdownBrowser = 'markdown-browser';
    case Other = 'other-bots';
    case Scripts = 'scripts';

    public function label(): string
    {
        return match ($this) {
            self::MarkdownBrowser => 'Coding agents posing as Chrome',
            self::Other => 'Other declared bots',
            self::Scripts => 'curl, libraries and unknown clients',
            default => $this->value,
        };
    }

    public function operator(): ?string
    {
        return match ($this) {
            self::ChatGptUser, self::OpenAiSearch, self::Gpt => 'OpenAI',
            self::ClaudeUser, self::ClaudeSearch, self::Claude => 'Anthropic',
            self::PerplexityUser, self::Perplexity => 'Perplexity',
            self::GoogleAgent, self::GoogleUrlContext, self::Google => 'Google',
            self::MistralUser => 'Mistral AI',
            self::MetaFetcher, self::Meta => 'Meta',
            self::AmazonUser, self::Amazon => 'Amazon',
            self::CommonCrawl => 'Common Crawl',
            self::Bytespider => 'ByteDance',
            self::Bing => 'Microsoft',
            self::Apple => 'Apple',
            self::Yandex => 'Yandex',
            self::Ahrefs => 'Ahrefs',
            self::Semrush => 'Semrush',
            self::MarkdownBrowser, self::Other, self::Scripts => null,
        };
    }

    public function audience(): Audience
    {
        return match ($this) {
            self::ChatGptUser, self::ClaudeUser, self::PerplexityUser, self::GoogleAgent, self::GoogleUrlContext,
            self::MistralUser, self::MetaFetcher, self::AmazonUser, self::MarkdownBrowser => Audience::AiAgents,
            self::OpenAiSearch, self::ClaudeSearch, self::Perplexity => Audience::AiSearch,
            self::Gpt, self::Claude, self::CommonCrawl, self::Meta, self::Amazon, self::Bytespider => Audience::AiTraining,
            self::Google, self::Bing, self::Apple, self::Yandex, self::Ahrefs, self::Semrush, self::Other => Audience::OtherBots,
            self::Scripts => Audience::Scripts,
        };
    }
}

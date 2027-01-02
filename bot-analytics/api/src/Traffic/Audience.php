<?php declare(strict_types = 1);

namespace App\Traffic;

/** Who reads the website. Everybody in a browser is one audience, which the dashboard does not break down. */
enum Audience: string
{
    case People = 'people';
    /** Fetches a page because its user has just asked about something. */
    case AiAgents = 'ai_agents';
    /** Indexes pages for the answers of AI assistants. */
    case AiSearch = 'ai_search';
    /** Collects pages to train models on. */
    case AiTraining = 'ai_training';
    /** Search engines, SEO tools and other crawlers that say who they are. */
    case OtherBots = 'other_bots';
    /** curl, HTTP libraries and everything else that may be anyone. */
    case Scripts = 'scripts';
}

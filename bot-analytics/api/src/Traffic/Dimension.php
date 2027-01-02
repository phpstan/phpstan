<?php declare(strict_types = 1);

namespace App\Traffic;

/** What TrafficQuery counts the requests by. Its SQL has the same values. */
enum Dimension: string
{
    /** By audience, in every interval of the period. */
    case Series = 'series';
    case Bots = 'bots';
    case Pages = 'pages';
    case MissingPages = 'missing_pages';
    case Referrers = 'referrers';
    case Countries = 'countries';
    case Formats = 'formats';
}

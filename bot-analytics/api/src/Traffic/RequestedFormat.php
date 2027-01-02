<?php declare(strict_types = 1);

namespace App\Traffic;

/** From the Accept header. */
enum RequestedFormat: string
{
    case Html = 'html';
    case Markdown = 'markdown';
}

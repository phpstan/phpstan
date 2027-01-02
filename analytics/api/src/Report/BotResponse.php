<?php declare(strict_types = 1);

namespace App\Report;

use App\Traffic\Audience;
use App\Traffic\Bot;

final readonly class BotResponse
{
    public function __construct(
        public Bot $bot,
        public string $label,
        public ?string $operator,
        public Audience $audience,
        public int $requests,
        public ?int $previous,
    ) {
    }
}

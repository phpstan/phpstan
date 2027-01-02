<?php declare(strict_types = 1);

namespace App\Athena;

final readonly class SavedQueryResponse
{
    public function __construct(
        public string $name,
        public string $description,
        public string $sql,
    ) {
    }
}

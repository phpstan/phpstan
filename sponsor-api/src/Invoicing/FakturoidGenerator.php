<?php declare(strict_types = 1);

namespace App\Invoicing;

/** What we need to know about a recurring invoice in Fakturoid. */
final readonly class FakturoidGenerator
{
    /**
     * @param int $lineId a line sent without its ID would be added as another one
     * @param int $netAmount euro cents
     * @param list<string> $tags
     * @param bool $isActive false while it is paused
     */
    public function __construct(public int $id, public int $lineId, public int $netAmount, public array $tags, public bool $isActive)
    {
    }
}

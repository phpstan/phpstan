<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** Fakturoid will issue the yearly invoice of a bank transfer. */
#[Event('sponsorship.fakturoid_generator_linked')]
final readonly class FakturoidGeneratorLinked
{
    public function __construct(public int $fakturoidGeneratorId)
    {
    }
}

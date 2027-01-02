<?php declare(strict_types = 1);

namespace App\Tests\PHPStan;

use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Event;
use Patchlevel\EventSourcing\Attribute\Id;
use Patchlevel\Hydrator\Normalizer\ObjectNormalizer;
use ReflectionMethod;
use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;

/** Tells the dead code detector what patchlevel reads and calls through attributes. */
final class PatchlevelUsageProvider extends ReflectionBasedMemberUsageProvider
{
    protected function shouldMarkMethodAsUsed(ReflectionMethod $method): ?VirtualUsageData
    {
        return $method->getAttributes(Apply::class) !== [] ? VirtualUsageData::withNote('patchlevel applies events with it') : null;
    }

    protected function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData
    {
        $class = $property->getDeclaringClass();
        if ($class->getAttributes(Event::class) !== [] || $class->getAttributes(ObjectNormalizer::class) !== []) {
            return VirtualUsageData::withNote('patchlevel saves it to the event store');
        }

        return $property->getAttributes(Id::class) !== [] ? VirtualUsageData::withNote('patchlevel names the stream after it') : null;
    }
}

<?php declare(strict_types = 1);

namespace App\Tests\PHPStan;

use ReflectionProperty;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;

/** Tells the dead code detector that Symfony's serializer reads what the API returns. */
final class ResponseUsageProvider extends ReflectionBasedMemberUsageProvider
{
    protected function shouldMarkPropertyAsRead(ReflectionProperty $property): ?VirtualUsageData
    {
        $class = $property->getDeclaringClass()->getName();

        return str_starts_with($class, 'App\\') && str_ends_with($class, 'Response') ? VirtualUsageData::withNote('the API returns it') : null;
    }
}

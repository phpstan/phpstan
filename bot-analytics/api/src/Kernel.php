<?php declare(strict_types = 1);

namespace App;

use Bref\SymfonyBridge\BrefKernel;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;

/** Lambda can write only to /tmp, where BrefKernel puts the cache. */
final class Kernel extends BrefKernel
{
    use MicroKernelTrait;
}

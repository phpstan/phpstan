<?php declare(strict_types = 1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return new Configuration()
    ->addPathToScan(__DIR__ . '/config/bundles.php', isDev: false)
    ->addPathToScan(__DIR__ . '/public', isDev: false)
    // reads the keys of Amp, see config/packages/security.yaml; only tests name its classes
    ->ignoreErrorsOnPackage('symfony/http-client', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackages([
        // MapQueryString
        'symfony/property-access',
        'symfony/property-info',
        // public/index.php and bin/console
        'symfony/console',
        'symfony/runtime',
        // config/*.yaml
        'symfony/yaml',
        'web-token/jwt-library',
    ], [ErrorType::UNUSED_DEPENDENCY]);

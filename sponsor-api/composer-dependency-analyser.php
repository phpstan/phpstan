<?php declare(strict_types = 1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return new Configuration()
    ->addPathToScan(__DIR__ . '/config/bundles.php', isDev: false)
    ->addPathToScan(__DIR__ . '/migrations', isDev: false)
    ->addPathToScan(__DIR__ . '/public', isDev: false)
    // the implementation behind symfony/http-client-contracts; only tests name its classes
    ->ignoreErrorsOnPackage('symfony/http-client', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackages([
        // reads the secrets of the Lambda functions
        'bref/secrets-loader',
        // MapRequestPayload
        'symfony/property-access',
        'symfony/property-info',
        'symfony/serializer',
        // the validator's Expression and Country constraints
        'symfony/expression-language',
        'symfony/intl',
        // public/index.php and bin/console
        'symfony/runtime',
        // config/*.yaml
        'league/flysystem-async-aws-s3',
        // MAILER_DSN in production
        'symfony/postmark-mailer',
        'symfony/yaml',
    ], [ErrorType::UNUSED_DEPENDENCY]);

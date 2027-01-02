<?php declare(strict_types = 1);

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\StreamOutput;

// The Lambda function that a deploy runs before it replaces the code of the others. An error rolls the deploy back.
return static function (): void {
    $application = new Application(new Kernel('prod', false));
    $application->setAutoExit(false);
    $output = new StreamOutput(STDERR);
    foreach (['doctrine:migrations:migrate --allow-no-migration', 'app:database:wait-for-indexes'] as $command) {
        if ($application->run(new StringInput($command . ' --no-interaction'), $output) !== 0) {
            throw new RuntimeException(sprintf('%s failed.', $command));
        }
    }
};

<?php declare(strict_types = 1);

return [
    Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all' => true],
    Symfony\Bundle\TwigBundle\TwigBundle::class => ['all' => true],
    Symfony\Bundle\SecurityBundle\SecurityBundle::class => ['all' => true],
    League\FlysystemBundle\FlysystemBundle::class => ['all' => true],
    Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class => ['all' => true],
    Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle::class => ['all' => true],
    Patchlevel\EventSourcingBundle\PatchlevelEventSourcingBundle::class => ['all' => true],
    Bref\Symfony\Messenger\BrefMessengerBundle::class => ['prod' => true],
    TacticMedia\RdsAuthBundle\RdsAuthBundle::class => ['prod' => true, 'dsql' => true],
];

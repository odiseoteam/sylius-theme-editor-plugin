<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    // Each test runs in a transaction, so the ones inside it need savepoints. DBAL 4 always uses
    // them, and DoctrineBundle 3 drops the option.
    if ('test' === $container->env() && method_exists(Connection::class, 'getEventManager')) {
        $container->extension('doctrine', ['dbal' => ['connections' => ['default' => ['use_savepoints' => true]]]]);
    }
};

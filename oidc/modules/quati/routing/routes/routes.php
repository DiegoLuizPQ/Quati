<?php

declare(strict_types=1);
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use SimpleSAML\Module\quati\Controller\Resume;

return static function (RoutingConfigurator $routes): void {
    $routes->add('quati-resume', '/resume')->methods(['POST'])->controller(Resume::class);
};

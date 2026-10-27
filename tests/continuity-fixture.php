<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
// Exercise the actual administrative command using synthetic configuration and databases only.
$argv = ['bin/oidc-continuity', '--authorize-mutum'];
require dirname(__DIR__).'/bin/oidc-continuity';

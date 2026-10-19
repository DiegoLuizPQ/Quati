<?php

declare(strict_types=1);
// CLI helper for browser tests; accepts only a synthetic test seed through stdin.
require dirname(__DIR__).'/vendor/autoload.php';
$secret = trim(stream_get_contents(STDIN));
if (!preg_match('/^[A-Z2-7]{16,128}$/', $secret)) {
    exit(1);
}echo OTPHP\TOTP::createFromSecret($secret)->now();

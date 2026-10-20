<?php

declare(strict_types=1);

// Test-only gate. It must run before autoloading, reading keys or connecting to any database.
$root = realpath(dirname(__DIR__));
$marker = $root.'/.quati-e2e.json';
$valid = false;
if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && getenv('QUATI_E2E_ROOT') === $root && basename($root) === 'app' && preg_match('/^quati-e2e-[A-Za-z0-9]+$/D', basename(dirname($root))) && is_file($marker) && !is_link($marker)) {
    $data = json_decode(file_get_contents($marker), true);
    $token = getenv('QUATI_E2E_TOKEN') ?: '';
    $valid = ($data['version'] ?? null) === 1 && ($data['root'] ?? null) === $root && preg_match('/^[a-f0-9]{64}$/D', $token) && is_string($data['token'] ?? null) && hash_equals($data['token'], $token) && (fileperms(dirname($root)) & 0077) === 0 && (fileperms($marker) & 0077) === 0;
}
if (!$valid) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Execução recusada: use npm test para criar uma cópia E2E isolada.\n");
    } else {
        http_response_code(404);
    }
    exit(1);
}

<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
// Used only by the local HTTPS test harness. Never route public production traffic here.
if (PHP_SAPI !== 'cli-server' || !in_array(getenv('APP_ENV'), ['dev', 'prod'], true) || getenv('APP_ORIGIN') !== 'https://localhost:18443') {
    http_response_code(404);
    exit;
}
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '18443';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$public = realpath(dirname(__DIR__).'/public');
$file = realpath($public.$path);
if ($file && str_starts_with($file, $public.'/') && is_file($file) && preg_match('/\.(css|js|webp|png|ico|svg)$/', $file)) {
    $ext = pathinfo($file, PATHINFO_EXTENSION);
    header('Content-Type: '.['css' => 'text/css','js' => 'application/javascript','webp' => 'image/webp','png' => 'image/png','ico' => 'image/x-icon','svg' => 'image/svg+xml'][$ext]);
    readfile($file);
    exit;
}
if (in_array($path, ['/rp/callback','/rp-two/callback','/rp-external/callback','/oidc/callback'], true)) {
    header('Content-Type: text/plain');
    echo 'Callback de teste';
    exit;
}
if ($path === '/_test/refresh-capabilities' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__.'/refresh-native-probe.php';
    exit;
}
if (str_starts_with($path, '/oidc/module.php/')) {
    $_SERVER['SCRIPT_NAME'] = '/oidc/module.php';
    $_SERVER['SCRIPT_FILENAME'] = $public.'/oidc/module.php';
    $_SERVER['PHP_SELF'] = $path;
    $_SERVER['PATH_INFO'] = substr($path, strlen('/oidc/module.php'));
    require $public.'/oidc/module.php';
    exit;
}
require $public.'/index.php';

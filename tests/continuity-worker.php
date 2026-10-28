<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
require dirname(__DIR__).'/oidc/vendor/autoload.php';
require dirname(__DIR__).'/oidc/vendor/simplesamlphp/simplesamlphp/src/_autoload.php';
$_SERVER['REQUEST_URI'] = '/oidc/module.php/oidc/token';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['HTTP_HOST'] = 'localhost:18443';
$_SERVER['SERVER_PORT'] = '18443';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REQUEST_METHOD'] = 'POST';

$input = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$ctx = require dirname(__DIR__).'/oidc/modules/quati/bootstrap.php';
if (($input['fault'] ?? '') === 'policy-deny') {
    $rules = $ctx['trusted']->configuration();
    $rules['mutum-web']['scopes'] = array_values(array_diff($rules['mutum-web']['scopes'], ['goootech:session']));
    $ctx['trusted'] = new App\Service\TrustedOidcClients($rules);
}
if (($input['fault'] ?? '') === 'central-commit') {
    $beforeNative = SimpleSAML\Database::getInstance()->read('SELECT id FROM oidc_access_token')->fetchAll(PDO::FETCH_COLUMN);
    $ctx['db'] = new class ($ctx['db']->getParams(), $ctx['db']->getDriver()) extends Doctrine\DBAL\Connection {
        public function commit(): void
        {
            throw new RuntimeException('simulated_lost_central_commit');
        }
    };
}
if (isset($input['barrier'])) {
    $barrier = dirname(__DIR__).'/var/e2e/'.basename($input['barrier']);
    touch($barrier.'.'.getmypid());
    $deadline = hrtime(true) + 5000000000;
    while (count(glob($barrier.'.*')) < 2) {
        if (hrtime(true) > $deadline) {
            throw new RuntimeException('barrier_timeout');
        } usleep(1000);
    }
}
$secret = json_decode(file_get_contents(__DIR__.'/../var/e2e/client-secret.json'), true)['secret'];
$request = (new Laminas\Diactoros\ServerRequest([], [], 'https://localhost:18443/oidc/module.php/oidc/token', 'POST'))->withHeader('Authorization', 'Basic '.base64_encode('mutum-web:'.$secret))->withParsedBody(['grant_type' => 'refresh_token','refresh_token' => $input['token']]);
$response = (new SimpleSAML\Module\quati\Continuity($ctx))->renew($request);
$proof = [];
if (isset($beforeNative)) {
    $afterNative = SimpleSAML\Database::getInstance()->read('SELECT id FROM oidc_access_token')->fetchAll(PDO::FETCH_COLUMN);
    $newIds = array_values(array_diff($afterNative, $beforeNative));
    $bindings = new App\Service\OidcSessionBindings($ctx['db']);
    $proof = ['unpublished_native_access' => count($newIds), 'unpublished_access_denied' => $newIds !== [] && array_reduce($newIds, static fn (bool $denied, string $id): bool => $denied && $bindings->valid($id, 'access') === null, true)];
}
echo json_encode($proof + ['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true), 'pid' => getmypid()], JSON_THROW_ON_ERROR);

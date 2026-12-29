<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
umask(0077);

function ensure(bool $ok, string $reason): void
{
    if (!$ok) throw new LogicException($reason);
}

try {
    $root = dirname(__DIR__);
    require $root.'/oidc/vendor/autoload.php';
    require $root.'/config/environment.php';
    $id = 'goootech-web';
    $origin = 'https://goootech.net';
    $issuer = 'https://quati.goootech.net';
    ensure(rtrim($_SERVER['APP_ORIGIN'] ?? '', '/') === $issuer && ($_SERVER['SSO_ENABLED'] ?? '') === '1'
        && App\Service\OidcContinuityPolicy::enabled(), 'SSO ou continuidade');
    $rule = (require $root.'/config/oidc-trusted-clients.php')[$id];
    $scopes = ['openid','email','profile','goootech:avatar','goootech:session'];
    $uris = [$origin.'/oidc/callback.php'];
    ensure($rule['scopes'] === $scopes && $rule['redirect_uris'] === $uris, 'política');
    putenv('SIMPLESAMLPHP_CONFIG_DIR='.$root.'/oidc/config');
    require $root.'/oidc/vendor/simplesamlphp/simplesamlphp/src/_autoload.php';
    $_SERVER['REQUEST_URI'] = '/oidc/module.php/oidc/';
    $_SERVER['SERVER_NAME'] = 'quati.goootech.net';
    $_SERVER['SERVER_PORT'] = '443';
    $_SERVER['HTTPS'] = 'on';
    $container = new SimpleSAML\Module\oidc\Services\Container();
    $repo = $container->get(SimpleSAML\Module\oidc\Repositories\ClientRepository::class);
    $existing = $repo->findById($id);
    $dir = '/home/goootech/web/goootech.net/private/portal';
    if (!file_exists(dirname($dir))) {
        ensure(realpath(dirname($dir, 2)) === dirname($dir, 2) && mkdir(dirname($dir), 0700), 'raiz privada');
    }
    ensure(realpath(dirname($dir)) === dirname($dir), 'diretório privado');
    foreach ([$dir, $dir.'/sessions'] as $folder) {
        if (!file_exists($folder)) ensure(mkdir($folder, 0700), 'criação');
        ensure(is_dir($folder) && realpath($folder) === $folder && (fileperms($folder)&0777) === 0700, 'permissões');
    }
    $file = $dir.'/config.json';
    if (!file_exists($file)) {
        ensure(!$existing, 'cliente existente sem configuração local');
        $data = compact('origin','issuer') + ['client'=>$id, 'secret'=>bin2hex(random_bytes(32)),
            'session_key'=>bin2hex(random_bytes(32))];
        $tmp = tempnam($dir, '.novo-');
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        ensure(file_put_contents($tmp, $json) === strlen($json) && link($tmp, $file), 'gravação');
        unlink($tmp);
    }
    ensure(is_file($file) && realpath($file) === $file && (fileperms($file)&0777) === 0600, 'configuração');
    $data = json_decode(file_get_contents($file), true, 8, JSON_THROW_ON_ERROR);
    ensure($data['client'] === $id && $data['origin'] === $origin && $data['issuer'] === $issuer
        && preg_match('/^[0-9a-f]{64}$/D', $data['secret']) && preg_match('/^[0-9a-f]{64}$/D', $data['session_key'])
        && $data['secret'] !== $data['session_key'], 'cliente local');
    if (!$existing) {
        $repo->add(new SimpleSAML\Module\oidc\Entities\ClientEntity(
            $id, $data['secret'], 'Goootech', 'Portal institucional', $uris, $scopes, true, true, 'quati-portal'
        ));
    }
    $client = $repo->findById($id);
    ensure($client && $client->isEnabled() && $client->isConfidential() && !$client->isExpired()
        && $client->getAuthSourceId() === 'quati-portal' && $client->getRedirectUris() === $uris
        && !array_diff($scopes, $client->getScopes()) && !array_diff($client->getScopes(), $scopes)
        && $repo->validateClient($id, $data['secret'], 'refresh_token'), 'registro divergente');
    echo "OK | goootech-web | confidencial, callback e escopos exatos\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro no registro do portal | '.($e::class === LogicException::class ? $e->getMessage() : $e::class)."\n");
    exit(1);
}

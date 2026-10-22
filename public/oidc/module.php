<?php

declare(strict_types=1);
$root = dirname(__DIR__, 2);
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
if (!is_file($root.'/oidc/vendor/autoload.php')) {
    http_response_code(503);
    exit('Provedor em homologação.');
}
require $root.'/oidc/vendor/autoload.php';
require $root.'/config/environment.php';
if (($_SERVER['SSO_ENABLED'] ?? '0') !== '1') {
    http_response_code(503);
    exit('Provedor em homologação.');
}
$path = $_SERVER['PATH_INFO'] ?? '';
if (!App\Service\OidcEntryPolicy::allowed($path, $_SERVER['REQUEST_METHOD'] ?? '', $_GET, $_POST)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'invalid_request','error_description' => 'Requisição não permitida pela política Quati.']);
    exit;
}
putenv('SIMPLESAMLPHP_CONFIG_DIR='.$root.'/oidc/config');
$base = $root.'/oidc/vendor/simplesamlphp/simplesamlphp/public';
require $base.'/_include.php';
$ctx = require $root.'/oidc/vendor/simplesamlphp/simplesamlphp/modules/quati/bootstrap.php';
$bindings = new App\Service\OidcSessionBindings($ctx['db']);
if ($path === '/oidc/token' && !$bindings->valid(is_string($_POST['code'] ?? null) ? $_POST['code'] : '', 'code')) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo '{"error":"invalid_grant"}';
    exit;
}
$verifiedAccess = null;
if ($path === '/oidc/userinfo') {
    try {
        $container = new SimpleSAML\Module\oidc\Services\Container();
        $server = $container->get(League\OAuth2\Server\ResourceServer::class);
        $verifiedAccess = $server->validateAuthenticatedRequest(Laminas\Diactoros\ServerRequestFactory::fromGlobals());
        if (!$bindings->valid((string)$verifiedAccess->getAttribute('oauth_access_token_id'), 'access')) {
            throw new RuntimeException('Sessão revogada.');
        }
        if (!is_array($verifiedAccess->getAttribute('oauth_scopes')) || !is_string($verifiedAccess->getAttribute('oauth_user_id'))) {
            throw new RuntimeException('Não é um access token.');
        }
    } catch (Throwable) {
        http_response_code(401);
        header('Content-Type: application/json');
        header('WWW-Authenticate: Bearer error="invalid_token"');
        echo '{"error":"invalid_token"}';
        exit;
    }
}
$processedState = null;
if ($path === '/oidc/authorization' && isset($_GET['AuthProcId'])) {
    try {
        $raw = SimpleSAML\Auth\State::parseStateID($_GET['AuthProcId'])['id'];
        SimpleSAML\Auth\State::validateStateId($raw);
        $processedState = SimpleSAML\Auth\State::loadState($raw, SimpleSAML\Auth\ProcessingChain::COMPLETED_STAGE, true);
        if (is_array($processedState)) {
            parse_str((string)parse_url($processedState[SimpleSAML\Auth\State::RESTART] ?? '', PHP_URL_QUERY), $parameters);
            $client = SimpleSAML\Module\quati\Flow::describe($parameters, $ctx);
            $automatic = $ctx['trusted']->automatic($client);
            if (($processedState['Attributes']['quatiConsentMode'][0] ?? '') === 'automatic' && !$automatic) {
                throw new RuntimeException('Autorização alterada.');
            }
        }
        if (!is_array($processedState) || !$bindings->claimContinuation($raw, $processedState['Attributes'] ?? [], 'native')) {
            throw new RuntimeException('Estado inválido.');
        }
        // The continuation claim is atomic in the database, independent of session-handler locking.
    } catch (Throwable $e) {
        $ctx['diagnostics']->record('', 'processing_return', 'failed', $e);
        http_response_code(400);
        echo 'Acesso inválido ou expirado. Inicie novamente pelo produto.';
        exit;
    }
}
$response = SimpleSAML\Module::process();
if (is_array($processedState)) {
    SimpleSAML\Auth\State::deleteState($processedState);
}

if ($path === '/oidc/authorization' && $response->isRedirect() && $response->headers->has('Location')) {
    parse_str((string)parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    if (is_string($query['code'] ?? null)) {
        $attributes = (new SimpleSAML\Auth\Simple('quati-portal'))->getAttributes();
        $bindings->bindCode($query['code'], (string)($attributes['uid'][0] ?? ''), (string)($attributes['quatiSessionVerifier'][0] ?? ''), (int)($attributes['quatiUserVersion'][0] ?? 0));
    }
}
if ($path === '/oidc/token' && $response->getStatusCode() === 200) {
    $tokens = json_decode((string)$response->getContent(), true, 32, JSON_THROW_ON_ERROR);
    // Read the token we just obtained from the upstream issuer using its maintained JWT library.
    $parsed = (new Lcobucci\JWT\Token\Parser(new Lcobucci\JWT\Encoding\JoseEncoder()))->parse($tokens['access_token']);
    $bindings->bindAccess((string)$_POST['code'], (string)$parsed->claims()->get('jti'), $parsed->claims()->get('exp')->getTimestamp());
}
// Add authorized profile claims only at the response boundary. Upstream OP persistence never receives plaintext PII.
if ($verifiedAccess && $response->getStatusCode() === 200) {
    $ctx = require $root.'/oidc/vendor/simplesamlphp/simplesamlphp/modules/quati/bootstrap.php';
    $id = $verifiedAccess->getAttribute('oauth_user_id');
    $scopes = $verifiedAccess->getAttribute('oauth_scopes');
    $user = $ctx['db']->fetchAssociative('SELECT * FROM users WHERE id = ? AND status = ? AND verified_at IS NOT NULL', [$id,'active']);
    if (!$user) {
        $response = new Symfony\Component\HttpFoundation\JsonResponse(['error' => 'invalid_token'], 401);
    } else {
        $crypto = new App\Service\Crypto(json_decode($_SERVER['DATA_KEYS'], true), $_SERVER['DATA_ACTIVE_KEY'], json_decode($_SERVER['MFA_KEYS'], true), $_SERVER['MFA_ACTIVE_KEY'], $_SERVER['EMAIL_INDEX_KEY']);
        $claims = json_decode((string)$response->getContent(), true, 32, JSON_THROW_ON_ERROR);
        if (in_array('email', $scopes, true)) {
            $claims['email'] = $crypto->decrypt($user['email_cipher'], 'email:'.$id);
            $claims['email_verified'] = true;
        }
        if (in_array('profile', $scopes, true)) {
            $claims['name'] = $crypto->decrypt($user['name_cipher'], 'name:'.$id);
        }
        $response->setContent(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
if ($path === '/oidc/.well-known/openid-configuration' && $response->getStatusCode() === 200) {
    $metadata = json_decode((string)$response->getContent(), true, 32, JSON_THROW_ON_ERROR);
    $response->setContent(json_encode(App\Service\OidcEntryPolicy::discovery($metadata), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
}
foreach (SimpleSAML\Configuration::getInstance()->getOptionalArray('headers.security', SimpleSAML\Configuration::DEFAULT_SECURITY_HEADERS) as $header => $value) {
    if (!$response->headers->has($header)) {
        $response->headers->set($header, $value);
    }
}
$response->send();

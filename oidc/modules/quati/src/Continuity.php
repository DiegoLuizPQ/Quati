<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati;

use App\Service\{OidcContinuityPolicy,OidcContinuityLedger,OidcContinuityReplay};
use Laminas\Diactoros\{ServerRequestFactory,Response};
use League\OAuth2\Server\{CryptKey};
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;
use League\OAuth2\Server\Exception\OAuthServerException;
use SimpleSAML\Module\oidc\{ModuleConfig,Helpers};
use SimpleSAML\Module\oidc\Services\Container;
use SimpleSAML\Module\oidc\Repositories\{AccessTokenRepository,RefreshTokenRepository,ClientRepository};
use SimpleSAML\Module\oidc\Factories\Entities\{RefreshTokenEntityFactory,AccessTokenEntityFactory,ClientEntityFactory};
use SimpleSAML\Module\oidc\Server\{AuthorizationServer,TokenIssuers\RefreshTokenIssuer};
use Symfony\Component\HttpFoundation\JsonResponse;

/** Opt-in adapter over published League/SSP grant and repository APIs. No vendor modification. */
final class Continuity
{
    private Container $c;
    private ModuleConfig $config;
    private \SimpleSAML\Database $native;
    private OidcContinuityLedger $ledger;
    private ClientRepository $clients;
    private AccessTokenRepository $access;
    private RefreshTokenRepository $refresh;
    private RefreshTokenIssuer $issuer;
    public function __construct(private array $ctx)
    {
        if (!OidcContinuityPolicy::enabled()) {
            throw new \RuntimeException('disabled');
        }
        $cfg = \SimpleSAML\Configuration::getInstance();
        if ($cfg->getOptionalArray('database.secondaries', []) || $cfg->getOptionalArray('database.slaves', [])) {
            throw new \RuntimeException('primary_required');
        }
        if (\Composer\InstalledVersions::getPrettyVersion('simplesamlphp/simplesamlphp-module-oidc') !== 'v6.4.6' || \Composer\InstalledVersions::getPrettyVersion('league/oauth2-server') !== '8.5.5') {
            throw new \RuntimeException('version_review_required');
        }
        $this->c = new Container();
        $this->config = $this->c->get(ModuleConfig::class);
        $this->native = \SimpleSAML\Database::getInstance();
        $this->assertTransactionalStorage();
        $this->ledger = new OidcContinuityLedger($ctx['db']);
        $this->clients = new ClientRepository($this->config, $this->native, null, $this->c->get(ClientEntityFactory::class));
        $this->access = new AccessTokenRepository($this->config, $this->native, null, $this->clients, $this->c->get(AccessTokenEntityFactory::class), $this->c->get(Helpers::class));
        $this->refresh = new RefreshTokenRepository($this->config, $this->native, null, $this->access, $this->c->get(RefreshTokenEntityFactory::class), $this->c->get(Helpers::class));
        $this->issuer = new RefreshTokenIssuer($this->c->get(Helpers::class), $this->refresh, $this->c->get(RefreshTokenEntityFactory::class), new class () extends \SimpleSAML\Module\oidc\Services\LoggerService {
            public function error(string|\Stringable $message, array $context = []): void
            {
                error_log('quati.continuity.native_issue_failed');
            }
        });
    }
    private function assertTransactionalStorage(): void
    {
        $central = $this->ctx['db'];
        $platform = $central->getDatabasePlatform();
        if (!($platform instanceof \Doctrine\DBAL\Platforms\SQLitePlatform)) {
            if (!($platform instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform)) {
                throw new \RuntimeException('transactional_storage_required');
            }
            foreach (['users', 'auth_sessions', 'oidc_session_bindings', 'oidc_continuity_families', 'oidc_continuity_refresh', 'oidc_continuity_access', 'oidc_continuity_activity'] as $table) {
                $engine = $central->fetchOne('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
                if (strtoupper((string)$engine) !== 'INNODB') {
                    throw new \RuntimeException('innodb_required');
                }
            }
        }
        if ($this->native->getDriver() !== 'sqlite') {
            if ($this->native->getDriver() !== 'mysql') {
                throw new \RuntimeException('transactional_storage_required');
            }
            $prefix = \SimpleSAML\Configuration::getInstance()->getOptionalString('database.prefix', '');
            foreach (['oidc_client', 'oidc_access_token', 'oidc_refresh_token'] as $table) {
                $engine = $this->native->read('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name', ['name' => $prefix.$table])->fetchColumn();
                if (strtoupper((string)$engine) !== 'INNODB') {
                    throw new \RuntimeException('innodb_required');
                }
            }
        }
    }
    private function authenticate(\Psr\Http\Message\ServerRequestInterface $request): string
    {
        // Same native repository authenticator, with a stricter first-party confidential-client gate.
        if ($request->getQueryParams() || $request->hasHeader('Origin') || $request->hasHeader('Sec-Fetch-Mode')) {
            throw new \RuntimeException('invalid_client');
        }
        if (!preg_match('/^Basic ([A-Za-z0-9+\/=]+)$/D', $request->getHeaderLine('Authorization'), $m)) {
            throw new \RuntimeException('invalid_client');
        }
        $decoded = base64_decode($m[1], true);
        if (!is_string($decoded) || !str_contains($decoded, ':')) {
            throw new \RuntimeException('invalid_client');
        }
        [$id,$secret] = array_map('urldecode', explode(':', $decoded, 2));
        $client = $this->clients->findById($id);
        $rule = $this->ctx['trusted']->configuration()[$id] ?? [];
        if (!in_array($id, ['mutum-web', 'casaplanejada-web', 'goootech-web'], true) || !$client || !$client->isEnabled() || !$client->isConfidential() || $client->getAuthSourceId() !== 'quati-portal' || $client->isExpired() || !in_array(OidcContinuityPolicy::SCOPE, $rule['scopes'] ?? [], true) || array_diff($rule['redirect_uris'] ?? [], $client->getRedirectUris()) || !in_array(OidcContinuityPolicy::SCOPE, $client->getScopes(), true) || !$this->clients->validateClient($id, $secret, 'refresh_token')) {
            throw new \RuntimeException('invalid_client');
        }
        return $id;
    }
    private function beginNative(): void
    {
        if ($this->native->getDriver() === 'sqlite') {
            $this->native->write('PRAGMA busy_timeout=5000');
        }
        $this->native->write($this->native->getDriver() === 'sqlite' ? 'BEGIN IMMEDIATE' : 'START TRANSACTION');
    }
    private function parse(string $jwt): array
    {
        $p = (new \Lcobucci\JWT\Token\Parser(new \Lcobucci\JWT\Encoding\JoseEncoder()))->parse($jwt);
        return [(string)$p->claims()->get('jti'), $p->claims()->get('exp')->getTimestamp()];
    }
    public function initial(array $tokens, array $binding): array
    {
        $request = ServerRequestFactory::fromGlobals();
        $id = $this->authenticate($request);
        [$jti,$expiry] = $this->parse($tokens['access_token']);
        $access = $this->access->findById($jti);
        if (!$access || $access->getUserIdentifier() !== $binding['user_id'] || $access->getClient()->getIdentifier() !== $id) {
            throw new \RuntimeException('invalid_grant');
        }
        $scopes = array_map(static fn ($s) => $s->getIdentifier(), $access->getScopes());
        if (!in_array(OidcContinuityPolicy::SCOPE, $scopes, true)) {
            return $tokens;
        }
        $db = $this->ctx['db'];
        $db->beginTransaction();
        $nativeOpen = false;
        try {
            $family = $this->ledger->create($binding, $id, $scopes, $jti, $expiry);
            $f = $this->ledger->lock($family);
            $this->beginNative();
            $nativeOpen = true;
            $refresh = $this->issuer->issue($access, new \DateInterval('PT'.min(3600, (int)$f['expires_at'] - time()).'S'));
            if (!$refresh) {
                throw new \RuntimeException('server_error');
            }
            $response = new BearerTokenResponse();
            $key = new CryptKey($this->config->getProtocolPrivateKeyPath());
            $access->setPrivateKey($key);
            $response->setPrivateKey($key);
            $response->setEncryptionKey($this->config->getEncryptionKey());
            $response->setAccessToken($access);
            $response->setRefreshToken($refresh);
            $nativeTokens = json_decode((string)$response->generateHttpResponse(new Response())->getBody(), true, 32, JSON_THROW_ON_ERROR);
            $this->ledger->register($family, $nativeTokens['refresh_token'], $refresh->getExpiryDateTime()->getTimestamp());
            $this->native->write('COMMIT');
            $nativeOpen = false;
            $db->commit();
            $tokens['refresh_token'] = $nativeTokens['refresh_token'];
            $tokens['session_expires_at'] = (int)$f['expires_at'];
            $tokens['idle_deadline'] = min((int)$f['human_at'] + 3600, (int)$f['expires_at']);
            return $tokens;
        } catch (\Throwable $e) {
            if ($nativeOpen) {
                try {
                    $this->native->write('ROLLBACK');
                } catch (\Throwable) {
                }
            }
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
    public function renew(\Psr\Http\Message\ServerRequestInterface $request): JsonResponse
    {
        $db = $this->ctx['db'];
        $nativeOpen = false;
        try {
            $id = $this->authenticate($request);
            $body = $request->getParsedBody();
            $raw = is_array($body) ? ($body['refresh_token'] ?? null) : null;
            if (!is_array($body) || ($body['client_id'] ?? $id) !== $id || !is_string($raw) || strlen($raw) > 16384 || !($familyId = $this->ledger->locate($raw))) {
                throw new \RuntimeException('invalid_grant');
            }
            $db->beginTransaction();
            $grant = new ContinuityGrant($this->refresh, $this->c->get(AccessTokenEntityFactory::class), $this->issuer);
            $grant->ledger = $this->ledger;
            $grant->familyId = $familyId;
            $grant->allowedScopes = $this->ctx['trusted']->configuration()[$id]['scopes'];
            $grant->beginNative = function () use (&$nativeOpen): void {
                $this->beginNative();
                $nativeOpen = true;
            };
            $server = new AuthorizationServer($this->clients, $this->access, $this->c->get(\SimpleSAML\Module\oidc\Repositories\ScopeRepository::class), new CryptKey($this->config->getProtocolPrivateKeyPath()), $this->config->getEncryptionKey(), new BearerTokenResponse(), $this->c->get(\SimpleSAML\Module\oidc\Server\RequestRules\RequestRulesManager::class));
            $server->enableGrantType($grant, new \DateInterval('PT5M'));
            // The native transaction opens only after acquiring the central write lock inside the grant.
            $grant->setRefreshTokenTTL(new \DateInterval('PT1H'));
            $response = $server->respondToAccessTokenRequest($request, new Response());
            $tokens = json_decode((string)$response->getBody(), true, 32, JSON_THROW_ON_ERROR);
            $f = $grant->family;
            if (!$f || $f['client_id'] !== $id || !$this->ledger->live($f)) {
                throw new \RuntimeException('invalid_grant');
            }
            [$jti,$expiry] = $this->parse($tokens['access_token']);
            $this->ledger->publishAccess($f['id'], $f, $jti, min($expiry, (int)$f['expires_at']));
            $this->ledger->register($f['id'], $tokens['refresh_token'], min(time() + 3600, (int)$f['expires_at']));
            // Fail-closed publication across two databases: native first, authoritative binding last.
            $this->native->write('COMMIT');
            $nativeOpen = false;
            $db->commit();
            $tokens['session_expires_at'] = (int)$f['expires_at'];
            $tokens['idle_deadline'] = min((int)$f['human_at'] + 3600, (int)$f['expires_at']);
            return new JsonResponse($tokens, 200, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
        } catch (\Throwable $e) {
            if ($nativeOpen) {
                try {
                    $this->native->write('ROLLBACK');
                } catch (\Throwable) {
                }
            }
            if ($db->isTransactionActive()) {
                if ($e instanceof OidcContinuityReplay) {
                    $db->commit();
                } else {
                    $db->rollBack();
                }
            }
            $type = $e instanceof OAuthServerException ? $e->getErrorType() : ($e instanceof \RuntimeException && in_array($e->getMessage(), ['invalid_client','invalid_grant'], true) ? $e->getMessage() : ($e instanceof OidcContinuityReplay ? 'invalid_grant' : 'temporarily_unavailable'));
            error_log(json_encode(['service' => 'quati', 'stage' => 'continuity_renew', 'result' => $type, 'error_class' => get_class($e)], JSON_THROW_ON_ERROR));
            return new JsonResponse(['error' => $type], $type === 'invalid_client' ? 401 : ($type === 'temporarily_unavailable' ? 503 : 400), ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
        }
    }
    public function activity(string $operation, \Psr\Http\Message\ServerRequestInterface $request): JsonResponse
    {
        try {
            $id = $this->authenticate($request);
            $body = $request->getParsedBody();
            if (!is_array($body) || array_diff(array_keys($body), ['access_token','challenge']) || !is_string($body['access_token'] ?? null)) {
                throw new \RuntimeException('invalid_request');
            }
            $bearer = $request->withHeader('Authorization', 'Bearer '.$body['access_token']);
            $verified = AccessTokenVerifier::verify($bearer, $this->ctx);
            if ($verified->getAttribute('oauth_client_id') !== $id || !in_array(OidcContinuityPolicy::SCOPE, $verified->getAttribute('oauth_scopes'), true)) {
                throw new \RuntimeException('invalid_grant');
            }
            $jti = $verified->getAttribute('oauth_access_token_id');
            $f = $this->ledger->access($jti);
            if (!$f || $f['client_id'] !== $id) {
                throw new \RuntimeException('invalid_grant');
            }
            $data = $this->ctx['db']->transactional(function () use ($operation, $f, $jti, $body) {
                return $operation === 'challenge' ? ['challenge' => $this->ledger->challenge($f, $jti), 'expires_in' => 30] : ['idle_deadline' => $this->ledger->activity($f, $jti, is_string($body['challenge'] ?? null) ? $body['challenge'] : '')];
            });
            return new JsonResponse($data, 200, ['Cache-Control' => 'no-store']);
        } catch (\Throwable $e) {
            $type = in_array($e->getMessage(), ['invalid_client','invalid_request','invalid_grant','slow_down'], true) ? $e->getMessage() : 'temporarily_unavailable';
            return new JsonResponse(['error' => $type], match ($type) {
                'invalid_client' => 401, 'slow_down' => 429, 'temporarily_unavailable' => 503, default => 400
            }, ['Cache-Control' => 'no-store']);
        }
    }
}

<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati;

use App\Service\OidcSessionBindings;
use League\OAuth2\Server\ResourceServer;
use Psr\Http\Message\ServerRequestInterface;
use SimpleSAML\Module\oidc\Repositories\{ClientRepository,AccessTokenRepository};
use SimpleSAML\Module\oidc\Services\Container;

/** Native signature/revocation checks plus issuer, registry and live Quati session binding. */
final class AccessTokenVerifier
{
    public static function verify(ServerRequestInterface $request, array $ctx): ServerRequestInterface
    {
        $header = $request->getHeaderLine('Authorization');
        if (!preg_match('/^Bearer ([A-Za-z0-9_.-]{32,16384})$/Di', $header, $match)) {
            throw new \RuntimeException('Token inválido.');
        }
        $container = new Container();
        $verified = $container->get(ResourceServer::class)->validateAuthenticatedRequest($request);
        $jwt = (new \Lcobucci\JWT\Token\Parser(new \Lcobucci\JWT\Encoding\JoseEncoder()))->parse($match[1]);
        $id = $verified->getAttribute('oauth_user_id');
        $clientId = $verified->getAttribute('oauth_client_id');
        $scopes = $verified->getAttribute('oauth_scopes');
        $jti = $verified->getAttribute('oauth_access_token_id');
        $binding = is_string($jti) ? (new OidcSessionBindings($ctx['db']))->valid($jti, 'access') : null;
        if (!is_string($id) || !is_string($clientId) || !is_array($scopes) || !$binding || $binding['user_id'] !== $id || $jwt->headers()->get('alg') !== 'RS256' || $jwt->claims()->get('iss') !== $ctx['origin'] || $jwt->claims()->get('aud') !== [$clientId] || !in_array('openid', $scopes, true)) {
            throw new \RuntimeException('Token inválido.');
        }
        $client = $container->get(ClientRepository::class)->findById($clientId);
        $stored = $container->get(AccessTokenRepository::class)->findById($jti);
        $storedScopes = $stored ? array_map(static fn ($scope): string => $scope->getIdentifier(), $stored->getScopes()) : [];
        if (array_diff($scopes, $storedScopes) || array_diff($storedScopes, $scopes) || !$client || !$client->isEnabled() || $client->isExpired() || !$stored || $stored->isRevoked() || $stored->getUserIdentifier() !== $id || $stored->getClient()->getIdentifier() !== $clientId || $stored->getExpiryDateTime()->getTimestamp() <= time() || array_diff($scopes, $client->getScopes())) {
            throw new \RuntimeException('Token inválido.');
        }
        return $verified->withAttribute('quati_client', $client);
    }
}

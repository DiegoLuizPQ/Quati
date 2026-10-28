<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati;

use App\Service\OidcContinuityLedger;
use Psr\Http\Message\ServerRequestInterface;

/** Only application authorization/atomicity is extended. OAuth validation stays upstream. */
final class ContinuityGrant extends \SimpleSAML\Module\oidc\Server\Grants\RefreshTokenGrant
{
    public ?array $family = null;
    public OidcContinuityLedger $ledger;
    public array $allowedScopes = [];
    public string $familyId;
    public \Closure $beginNative;
    protected function validateOldRefreshToken(ServerRequestInterface $request, $clientId): array
    {
        // Upstream respondToAccessTokenRequest authenticated the client before this extension point.
        $raw = $this->getRequestParameter('refresh_token', $request);
        if (!is_string($raw) || strlen($raw) > 16384) {
            throw new \RuntimeException('invalid_grant');
        }
        $this->family = $this->ledger->consume($raw, (string)$clientId, $this->familyId);
        ($this->beginNative)();
        $data = parent::validateOldRefreshToken($request, $clientId);
        if (array_diff($data['scopes'], $this->allowedScopes) || $data['user_id'] !== $this->family['user_id'] || array_diff($data['scopes'], $this->clientRepository->getClientEntity($clientId)->getScopes()) || array_diff($data['scopes'], json_decode($this->family['scopes'], true, 16, JSON_THROW_ON_ERROR))) {
            throw new \RuntimeException('invalid_grant');
        }
        $this->setRefreshTokenTTL(new \DateInterval('PT'.min(3600, (int)$this->family['expires_at'] - time()).'S'));
        return $data;
    }
    protected function issueAccessToken(\DateInterval $accessTokenTTL, \League\OAuth2\Server\Entities\ClientEntityInterface $client, $userIdentifier = null, array $scopes = [], ?string $authCodeId = null, ?array $requestedClaims = null): \SimpleSAML\Module\oidc\Entities\Interfaces\AccessTokenEntityInterface
    {
        $ttl = min(300, (int)$this->family['expires_at'] - time());
        if ($ttl <= 0) {
            throw new \RuntimeException('invalid_grant');
        }
        return parent::issueAccessToken(new \DateInterval('PT'.$ttl.'S'), $client, $userIdentifier, $scopes, $authCodeId, $requestedClaims);
    }

}

<?php

declare(strict_types=1);

namespace App\Service;

/** Deployment policy in front of the upstream OP; token validation/issuance stays in SimpleSAMLphp. */
final class OidcEntryPolicy
{
    public static function allowed(string $path, string $method, array $query, array $body, ?TrustedOidcClients $trusted = null): bool
    {
        $routes = ['/oidc/.well-known/openid-configuration' => ['GET'],'/oidc/authorization' => ['GET'],'/oidc/token' => ['POST'],'/oidc/userinfo' => ['GET','POST'],'/oidc/jwks' => ['GET'],'/oidc/end-session' => ['GET','POST'],'/quati/profile' => ['GET'],'/quati/avatar' => ['GET'],'/quati/cancellation-mfa' => ['POST'],'/quati/resume' => ['POST'],'/core/postredirect' => ['GET','POST']];
        if (OidcContinuityPolicy::enabled()) {
            $routes['/quati/activity-challenge'] = ['POST'];
            $routes['/quati/activity'] = ['POST'];
        }
        if (!isset($routes[$path]) || !in_array($method, $routes[$path], true)) {
            return false;
        }
        if ($path === '/quati/cancellation-mfa' && ($query !== [] || $body !== [])) {
            return false;
        }
        if ($path === '/oidc/authorization') {
            // A resumed native processing-chain state is checked by the upstream OP, not reconstructed here.
            if (isset($query['AuthProcId'])) {
                return count($query) === 1 && is_string($query['AuthProcId']) && strlen($query['AuthProcId']) <= 2048 && (bool)preg_match('/^_[a-f0-9]+(?::https:\/\/[^\s]+)?$/D', $query['AuthProcId']);
            }
            foreach ($query as $v) {
                if (!is_string($v)) {
                    return false;
                }
            }
            if (isset($query['request'],$query['request_uri']) || isset($query['request']) || isset($query['request_uri'])) {
                return false;
            }
            if (($query['response_type'] ?? '') !== 'code' || ($query['code_challenge_method'] ?? '') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $query['code_challenge'] ?? '')) {
                return false;
            }
            if (strlen($query['state'] ?? '') < 16 || strlen($query['state'] ?? '') > 512 || strlen($query['nonce'] ?? '') < 16 || strlen($query['nonce'] ?? '') > 512) {
                return false;
            }
            $scopes = preg_split('/\s+/', trim($query['scope'] ?? ''));
            if (!in_array('openid', $scopes, true) || array_diff($scopes, array_merge(['openid','email','profile'], OidcPersonalData::SCOPES, OidcContinuityPolicy::scopes()))) {
                return false;
            }
            if (array_intersect($scopes, array_merge(OidcPersonalData::SCOPES, OidcContinuityPolicy::scopes()))) {
                if ($trusted === null) {
                    return false;
                }
                try {
                    $trusted->assertScopes($query['client_id'] ?? '', $scopes);
                } catch (\InvalidArgumentException) {
                    return false;
                }
            }
            if (isset($query['prompt']) && !in_array($query['prompt'], ['none','consent'], true)) {
                return false;
            }
            // prompt=login/max_age require tested step-up propagation; fail closed until that increment.
            if (isset($query['max_age']) || isset($query['acr_values']) || ($query['response_mode'] ?? 'query') !== 'query') {
                return false;
            }
        }
        if ($path === '/oidc/token' && !in_array($body['grant_type'] ?? '', OidcContinuityPolicy::enabled() ? ['authorization_code','refresh_token'] : ['authorization_code'], true)) {
            return false;
        }
        return true;
    }
    public static function discovery(array $metadata): array
    {
        $metadata['response_types_supported'] = ['code'];
        $metadata['grant_types_supported'] = OidcContinuityPolicy::enabled() ? ['authorization_code','refresh_token'] : ['authorization_code'];
        $metadata['code_challenge_methods_supported'] = ['S256'];
        $metadata['scopes_supported'] = array_merge(['openid','email','profile'], OidcPersonalData::SCOPES, OidcContinuityPolicy::scopes());
        if (isset($metadata['issuer'])) {
            $metadata['goootech_profile_endpoint'] = rtrim($metadata['issuer'], '/').'/oidc/module.php/quati/profile';
            $metadata['goootech_avatar_endpoint'] = rtrim($metadata['issuer'], '/').'/oidc/module.php/quati/avatar';
        }
        return $metadata;
    }
}

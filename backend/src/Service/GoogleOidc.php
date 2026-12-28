<?php

declare(strict_types=1);

namespace App\Service;

use Firebase\JWT\{JWK, JWT};
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class GoogleOidc
{
    public function __construct(
        private string $origin,
        private string $clientId,
        #[\SensitiveParameter] private string $clientSecret,
        private bool $enabled,
    ) {}

    public function available(): bool
    {
        return $this->enabled && str_ends_with($this->clientId, '.apps.googleusercontent.com')
            && trim($this->clientSecret) !== '' && str_starts_with($this->origin, 'https://');
    }

    private function callback(): string
    {
        return rtrim($this->origin, '/').'/google/retorno';
    }

    public function start(SessionInterface $session): string
    {
        if (!$this->available()) {
            throw new \LogicException('Google indisponível.');
        }
        foreach (['login_mfa', 'login_email', 'registration', 'registration_security', 'google_pending'] as $key) {
            $session->remove($key);
        }
        $session->migrate(true);
        $flow = ['state' => bin2hex(random_bytes(32)), 'nonce' => bin2hex(random_bytes(32)),
            'verifier' => bin2hex(random_bytes(48)), 'expires' => time() + 300];
        $session->set('google_flow', $flow);
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->clientId, 'redirect_uri' => $this->callback(),
            'response_type' => 'code', 'scope' => 'openid email', 'prompt' => 'select_account',
            'state' => $flow['state'], 'nonce' => $flow['nonce'], 'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '='),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function finish(SessionInterface $session, #[\SensitiveParameter] array $query): array
    {
        $flow = $session->remove('google_flow');
        if (!$this->available() || !$flow || $flow['expires'] <= time() || isset($query['error'])
            || !is_string($query['state'] ?? null) || !hash_equals($flow['state'], $query['state'])
            || !is_string($query['code'] ?? null) || !$query['code'] || strlen($query['code']) > 4096) {
            throw new \UnexpectedValueException();
        }
        // No profiler, automatic retries, user-supplied URLs or token persistence.
        $http = HttpClient::create(['max_redirects' => 0, 'timeout' => 5, 'max_duration' => 10]);
        $tokens = $http->request('POST', 'https://oauth2.googleapis.com/token', ['body' => [
            'code' => $query['code'], 'code_verifier' => $flow['verifier'], 'grant_type' => 'authorization_code',
            'redirect_uri' => $this->callback(), 'client_id' => $this->clientId, 'client_secret' => $this->clientSecret,
        ]])->toArray();
        $keys = $http->request('GET', 'https://www.googleapis.com/oauth2/v3/certs')->toArray();
        return $this->identity($tokens['id_token'] ?? '', $keys, $flow['nonce']);
    }

    public function identity(#[\SensitiveParameter] string $token, array $keys, string $nonce): array
    {
        $signing = array_filter($keys['keys'] ?? [], static fn ($k) =>
            ($k['alg'] ?? '') === 'RS256' && ($k['use'] ?? '') === 'sig' && ($k['kty'] ?? '') === 'RSA');
        $claims = JWT::decode($token, JWK::parseKeySet(['keys' => $signing]));
        if (!in_array($claims->iss ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)
            || ($claims->aud ?? null) !== $this->clientId
            || (isset($claims->azp) && $claims->azp !== $this->clientId)
            || !is_int($claims->exp ?? null) || !is_int($claims->iat ?? null)
            || $claims->iat < time() - 360 || $claims->iat > time() + 30
            || !is_string($claims->nonce ?? null) || !hash_equals($nonce, $claims->nonce)
            || !is_string($claims->sub ?? null) || !preg_match('/^[!-~]{1,255}$/D', $claims->sub)
            || ($claims->email_verified ?? null) !== true || !is_string($claims->email ?? null)) {
            throw new \UnexpectedValueException();
        }
        return ['sub' => $claims->sub, 'email' => $claims->email,
            'authoritative' => str_ends_with(strtolower($claims->email), '@gmail.com')
                || (is_string($claims->hd ?? null) && trim($claims->hd) !== '')];
    }
}

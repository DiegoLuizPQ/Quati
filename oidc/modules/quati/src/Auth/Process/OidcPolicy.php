<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati\Auth\Process;

use SimpleSAML\Auth\ProcessingFilter;

final class OidcPolicy extends ProcessingFilter
{
    public function process(array &$state): void
    {
        $ctx = require dirname(__DIR__, 3).'/bootstrap.php';
        $p = $state['Oidc']['AuthorizationRequestParameters'] ?? [];
        if (($p['response_type'] ?? '') !== 'code' || ($p['code_challenge_method'] ?? '') !== 'S256') {
            throw new \RuntimeException('Quati exige Authorization Code com PKCE S256.');
        }
        $scopes = preg_split('/\s+/', trim((string)($p['scope'] ?? '')));
        if (!in_array('openid', $scopes, true) || array_diff($scopes, ['openid','email','profile'])) {
            throw new \RuntimeException('Escopo não permitido.');
        }
        $a = $state['Attributes'] ?? [];
        $id = $a['uid'][0] ?? '';
        $verifier = $a['quatiSessionVerifier'][0] ?? '';
        $version = $a['quatiUserVersion'][0] ?? 0;
        if (!$ctx['db']->fetchOne('SELECT s.id FROM auth_sessions s JOIN users u ON u.id = s.user_id WHERE s.user_id = ? AND s.verifier = ? AND s.revoked_at IS NULL AND s.expires_at > ? AND s.last_seen > ? AND u.status = ? AND u.verified_at IS NOT NULL AND u.cpf_cipher IS NOT NULL AND u.cpf_lookup IS NOT NULL AND u.security_version = ?', [$id,$verifier,time(),time() - 1800,'active',$version])) {
            throw new \RuntimeException('A sessão Quati expirou ou foi revogada.');
        }
    }
}

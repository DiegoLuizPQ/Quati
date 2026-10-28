<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final class OidcSessionBindings
{
    public function __construct(private Connection $db)
    {
    }
    public function bindCode(string $code, string $id, string $sessionVerifier, int $version): void
    {
        $this->db->insert('oidc_session_bindings', ['verifier' => hash('sha256', $code),'purpose' => 'code','user_id' => $id,'session_verifier' => $sessionVerifier,'user_version' => $version,'expires_at' => time() + 60]);
    }
    public function valid(string $artifact, string $purpose): ?array
    {
        if (!in_array($purpose, ['code','access'], true)) {
            throw new \InvalidArgumentException();
        }
        if ($purpose === 'access' && OidcContinuityPolicy::enabled() && !(new OidcContinuityLedger($this->db))->accessAllowed($artifact)) {
            return null;
        }
        return $this->db->fetchAssociative('SELECT b.* FROM oidc_session_bindings b JOIN users u ON u.id = b.user_id AND u.security_version = b.user_version JOIN auth_sessions s ON s.user_id = b.user_id AND s.verifier = b.session_verifier WHERE b.verifier = ? AND b.purpose = ? AND b.expires_at > ? AND b.consumed_at IS NULL AND u.status = ? AND u.verified_at IS NOT NULL AND u.cpf_cipher IS NOT NULL AND u.cpf_lookup IS NOT NULL AND s.revoked_at IS NULL AND s.expires_at > ? AND s.last_seen > ?', [hash('sha256', $artifact),$purpose,time(),'active',time(),time() - OidcContinuityPolicy::idle()]) ?: null;
    }
    public function bindAccess(string $code, string $jti, int $expiry): void
    {
        $this->db->transactional(function () use ($code, $jti, $expiry) {
            $binding = $this->valid($code, 'code');
            if (!$binding || $this->db->executeStatement('UPDATE oidc_session_bindings SET consumed_at = ? WHERE verifier = ? AND consumed_at IS NULL', [time(),hash('sha256', $code)]) !== 1) {
                throw new \RuntimeException('Sessão OIDC inválida.');
            }
            $this->db->insert('oidc_session_bindings', ['verifier' => hash('sha256', $jti),'purpose' => 'access','user_id' => $binding['user_id'],'session_verifier' => $binding['session_verifier'],'user_version' => $binding['user_version'],'expires_at' => min(time() + 300, $expiry)]);
        });
    }
    public function bindContinuation(string $key, array $attributes, string $purpose): void
    {
        if (!in_array($purpose, ['source', 'native'], true)) {
            throw new \InvalidArgumentException();
        }
        $this->db->insert('oidc_session_bindings', ['verifier' => hash('sha256', 'oidc-return:'.$purpose.':'.$key), 'purpose' => $purpose, 'user_id' => $attributes['uid'][0], 'session_verifier' => $attributes['quatiSessionVerifier'][0], 'user_version' => $attributes['quatiUserVersion'][0], 'expires_at' => time() + 60]);
    }
    public function claimContinuation(string $key, array $attributes, string $purpose): bool
    {
        if (!in_array($purpose, ['source', 'native'], true)) {
            throw new \InvalidArgumentException();
        }
        return $this->db->executeStatement('UPDATE oidc_session_bindings SET consumed_at = ? WHERE verifier = ? AND purpose = ? AND user_id = ? AND user_version = ? AND session_verifier = ? AND consumed_at IS NULL AND expires_at > ? AND EXISTS (SELECT 1 FROM users u JOIN auth_sessions s ON s.user_id = u.id WHERE u.id = oidc_session_bindings.user_id AND u.security_version = oidc_session_bindings.user_version AND u.status = \'active\' AND u.verified_at IS NOT NULL AND u.cpf_cipher IS NOT NULL AND u.cpf_lookup IS NOT NULL AND s.verifier = oidc_session_bindings.session_verifier AND s.revoked_at IS NULL AND s.expires_at > ? AND s.last_seen > ?)', [time(), hash('sha256', 'oidc-return:'.$purpose.':'.$key), $purpose, $attributes['uid'][0] ?? '', $attributes['quatiUserVersion'][0] ?? 0, $attributes['quatiSessionVerifier'][0] ?? '', time(), time(), time() - OidcContinuityPolicy::idle()]) === 1;
    }

}

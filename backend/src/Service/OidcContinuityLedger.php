<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

/** Application authorization state, not a token codec or OAuth implementation. */
final class OidcContinuityLedger
{
    public function __construct(private Connection $db)
    {
    }
    public function create(array $binding, string $client, array $scopes, string $jti, int $accessExpiry): string
    {
        $session = $this->db->fetchAssociative('SELECT * FROM auth_sessions WHERE verifier = ? AND user_id = ?', [$binding['session_verifier'], $binding['user_id']]);
        if (!$session) {
            throw new \RuntimeException('invalid_grant');
        }
        $id = bin2hex(random_bytes(32));
        $this->db->insert('oidc_continuity_families', ['id' => $id, 'user_id' => $binding['user_id'], 'user_version' => $binding['user_version'], 'session_verifier' => $binding['session_verifier'], 'client_id' => $client, 'scopes' => json_encode(array_values($scopes), JSON_THROW_ON_ERROR), 'created_at' => time(), 'expires_at' => min((int)$session['expires_at'], (int)$session['created_at'] + 43200), 'lock_version' => 0, 'challenge_at' => 0, 'human_at' => time()]);
        $this->publishAccess($id, $binding, $jti, $accessExpiry, false);
        return $id;
    }
    public function family(string $id): ?array
    {
        return $this->db->fetchAssociative('SELECT * FROM oidc_continuity_families WHERE id = ?', [$id]) ?: null;
    }
    public function lock(string $id): array
    {
        // First statement is a write: serializes SQLite processes and locks the row in InnoDB.
        $this->db->executeStatement('UPDATE oidc_continuity_families SET lock_version = lock_version + 1 WHERE id = ?', [$id]);
        $f = $this->family($id);
        if (!$f || !$this->live($f)) {
            throw new \RuntimeException('invalid_grant');
        }
        return $f;
    }
    public function live(array $f): bool
    {
        return !$f['revoked_at'] && (int)$f['human_at'] > time() - 3600 && (int)$f['expires_at'] > time() && (new OidcSessionGuard($this->db))->valid(['uid' => [$f['user_id']], 'quatiSessionVerifier' => [$f['session_verifier']], 'quatiUserVersion' => [$f['user_version']]], $this->db->isTransactionActive());
    }
    public function token(string $raw): ?array
    {
        return $this->db->fetchAssociative('SELECT * FROM oidc_continuity_refresh WHERE verifier = ?', [hash('sha256', $raw)]) ?: null;
    }
    public function locate(string $raw): ?string
    {
        // Routing only, in autocommit: retain no refresh lock or RR snapshot for consumption.
        if ($this->db->isTransactionActive()) {
            throw new \LogicException('continuity_route_requires_autocommit');
        }
        $id = $this->db->fetchOne('SELECT family_id FROM oidc_continuity_refresh WHERE verifier = ?', [hash('sha256', $raw)]);
        return is_string($id) ? $id : null;
    }
    public function consume(string $raw, string $client, string $familyId): array
    {
        if (!$this->db->isTransactionActive()) {
            throw new \LogicException('continuity_consume_requires_transaction');
        }
        $hash = hash('sha256', $raw);
        $currentRead = $this->db->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\SQLitePlatform ? '' : ' FOR UPDATE';
        // Exact PK write locks ONLY the family first. Never read-lock refresh before it.
        $this->db->executeStatement('UPDATE oidc_continuity_families SET lock_version = lock_version + 1 WHERE id = ?', [$familyId]);
        $f = $this->db->fetchAssociative('SELECT * FROM oidc_continuity_families WHERE id = ?'.$currentRead, [$familyId]);
        $token = $this->db->fetchAssociative('SELECT * FROM oidc_continuity_refresh WHERE verifier = ?'.$currentRead, [$hash]);
        if (!$token || $token['family_id'] !== $familyId) {
            throw new \RuntimeException('invalid_grant');
        }
        if (!$f || $f['client_id'] !== $client || !$this->live($f)) {
            throw new \RuntimeException('invalid_grant');
        }
        if ($token['consumed_at'] !== null) {
            $this->revoke($f['id']);
            // Caller commits this revocation even though no new native token will be issued.
            throw new OidcContinuityReplay();
        }
        if ((int)$token['expires_at'] <= time() || $this->db->executeStatement('UPDATE oidc_continuity_refresh SET consumed_at = ? WHERE verifier = ? AND consumed_at IS NULL', [time(), $hash]) !== 1) {
            throw new \RuntimeException('invalid_grant');
        }
        return $f;
    }
    public function register(string $id, string $raw, int $expiry): void
    {
        $this->db->insert('oidc_continuity_refresh', ['verifier' => hash('sha256', $raw), 'family_id' => $id, 'expires_at' => $expiry]);
    }
    public function publishAccess(string $id, array $f, string $jti, int $expiry, bool $insert = true): void
    {
        if ($insert) {
            $this->db->insert('oidc_session_bindings', ['verifier' => hash('sha256', $jti), 'purpose' => 'access', 'user_id' => $f['user_id'], 'session_verifier' => $f['session_verifier'], 'user_version' => $f['user_version'], 'expires_at' => $expiry]);
        }
        $this->db->insert('oidc_continuity_access', ['verifier' => hash('sha256', $jti), 'family_id' => $id, 'expires_at' => $expiry]);
    }
    public function access(string $jti): ?array
    {
        return $this->db->fetchAssociative('SELECT f.* FROM oidc_continuity_families f JOIN oidc_continuity_access a ON a.family_id = f.id WHERE a.verifier = ? AND a.expires_at > ?', [hash('sha256', $jti), time()]) ?: null;
    }
    public function accessAllowed(string $jti): bool
    {
        $row = $this->db->fetchAssociative('SELECT f.* FROM oidc_continuity_access a JOIN oidc_continuity_families f ON f.id = a.family_id WHERE a.verifier = ?', [hash('sha256', $jti)]);
        return !$row || $this->live($row);
    }
    public function revoke(string $id): void
    {
        $this->db->executeStatement('UPDATE oidc_continuity_families SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL', [time(), $id]);
        // Durable denial in the existing guard too, including after the feature gate is disabled.
        $this->db->executeStatement('UPDATE oidc_session_bindings SET consumed_at = ? WHERE purpose = ? AND consumed_at IS NULL AND verifier IN (SELECT verifier FROM oidc_continuity_access WHERE family_id = ?)', [time(), 'access', $id]);
    }
    public function challenge(array $f, string $jti): string
    {
        $f = $this->lock($f['id']);
        if ((int)$f['challenge_at'] > time() - 30) {
            throw new \RuntimeException('slow_down');
        }
        $nonce = bin2hex(random_bytes(32));
        $this->db->update('oidc_continuity_families', ['challenge_at' => time()], ['id' => $f['id']]);
        $this->db->insert('oidc_continuity_activity', ['verifier' => hash('sha256', $nonce), 'family_id' => $f['id'], 'access_verifier' => hash('sha256', $jti), 'expires_at' => time() + 30]);
        return $nonce;
    }
    public function activity(array $f, string $jti, string $nonce): int
    {
        $f = $this->lock($f['id']);
        if ($this->db->executeStatement('UPDATE oidc_continuity_activity SET consumed_at = ? WHERE verifier = ? AND family_id = ? AND access_verifier = ? AND consumed_at IS NULL AND expires_at > ?', [time(), hash('sha256', $nonce), $f['id'], hash('sha256', $jti), time()]) !== 1) {
            throw new \RuntimeException('invalid_request');
        }
        // Quati time only. Neither client time nor user/sid supplied by a browser is accepted.
        $this->db->executeStatement('UPDATE auth_sessions SET last_seen = ? WHERE verifier = ? AND user_id = ? AND revoked_at IS NULL AND expires_at > ? AND last_seen > ?', [time(), $f['session_verifier'], $f['user_id'], time(), time() - 3600]);
        if (!$this->live($f)) {
            throw new \RuntimeException('invalid_grant');
        }
        $this->db->update('oidc_continuity_families', ['human_at' => time()], ['id' => $f['id']]);
        return min(time() + 3600, (int)$f['expires_at']);
    }
}

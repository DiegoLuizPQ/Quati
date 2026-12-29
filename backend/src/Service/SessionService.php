<?php

declare(strict_types=1);

namespace App\Service;

use App\Security\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\{Request,Cookie,Response};

final class SessionService
{
    public const TRUST_COOKIE = '__Host-quati_trusted';
    public function __construct(private Connection $db, private AccountService $accounts)
    {
    }
    public function trusted(Request $r, string $id): ?array
    {
        $token = $r->cookies->get(self::TRUST_COOKIE, '');
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $device = $this->db->fetchAssociative('SELECT * FROM trusted_devices WHERE user_id = ? AND verifier = ? AND revoked_at IS NULL AND expires_at > ?', [$id,hash('sha256', $token),time()]) ?: null;
        if ($device) {
            $this->db->update('trusted_devices', ['last_seen' => time()], ['id' => $device['id']]);
        }return $device;
    }
    public function start(Request $r, User $u, Response $response, bool $freshMfa): void
    {
        $session = $r->getSession();
        $session->migrate(true);
        $verifier = bin2hex(random_bytes(32));
        $now = time();
        $id = AccountService::id();
        $trusted = $this->trusted($r, $u->id);
        if ($freshMfa && $r->request->get('trust') === '1') {
            $token = bin2hex(random_bytes(32));
            $deviceId = AccountService::id();
            $this->db->insert('trusted_devices', ['id' => $deviceId,'user_id' => $u->id,'verifier' => hash('sha256', $token),'label' => $this->label($r),'created_at' => $now,'last_seen' => $now,'expires_at' => $now + 2592000]);
            $response->headers->setCookie(Cookie::create(self::TRUST_COOKIE, $token, $now + 2592000, '/', null, true, true, false, 'lax'));
            $trusted = ['id' => $deviceId];
            $this->accounts->audit($u->id, 'device.trusted');
        }
        $this->db->insert('auth_sessions', ['id' => $id,'user_id' => $u->id,'verifier' => hash('sha256', $verifier),'label' => $this->label($r),'created_at' => $now,'last_seen' => $now,'expires_at' => $now + 43200,'trusted_id' => $trusted['id'] ?? null]);
        $session->set('quati_verifier', $verifier);
        $session->set('quati_session_id', $id);
        $session->set('quati_mfa_at', $freshMfa ? $now : 0);
        $this->accounts->audit($u->id, 'login.success');
    }
    public function valid(Request $r, User $u): bool
    {
        $v = $r->getSession()->get('quati_verifier');
        if (!is_string($v)) {
            return false;
        }
        // Consultar a presença na página institucional não constitui atividade.
        if ($r->getPathInfo() === '/sso/presenca') {
            return (bool)$this->db->fetchOne('SELECT id FROM auth_sessions WHERE user_id = ? AND verifier = ? AND revoked_at IS NULL AND expires_at > ? AND last_seen > ?', [$u->id,hash('sha256', $v),time(),time() - OidcContinuityPolicy::idle()]);
        }
        // Conditional update is also the revocation/inactivity check, not an untrusted browser timestamp.
        return $this->db->executeStatement('UPDATE auth_sessions SET last_seen = ? WHERE user_id = ? AND verifier = ? AND revoked_at IS NULL AND expires_at > ? AND last_seen > ?', [time(),$u->id,hash('sha256', $v),time(),time() - OidcContinuityPolicy::idle()]) === 1 || (bool)$this->db->fetchOne('SELECT id FROM auth_sessions WHERE user_id = ? AND verifier = ? AND revoked_at IS NULL AND expires_at > ? AND last_seen > ?', [$u->id,hash('sha256', $v),time(),time() - OidcContinuityPolicy::idle()]);
    }
    public function end(Request $r): void
    {
        $v = $r->getSession()->get('quati_verifier');
        if (is_string($v)) {
            $owner = $this->db->fetchOne('SELECT user_id FROM auth_sessions WHERE verifier = ?', [hash('sha256', $v)]);
            $changed = $this->db->executeStatement('UPDATE auth_sessions SET revoked_at = ? WHERE verifier = ? AND revoked_at IS NULL', [time(),hash('sha256', $v)]);
            if ($changed && is_string($owner)) {
                $this->accounts->audit($owner, 'logout.success');
            }
        }
    }
    public function revoke(string $table, string $id, string $owner): bool
    {
        if (!in_array($table, ['auth_sessions','trusted_devices'], true)) {
            throw new \InvalidArgumentException();
        }
        return $this->db->transactional(function () use ($table, $id, $owner) {
            $n = $this->db->executeStatement("UPDATE $table SET revoked_at = ? WHERE id = ? AND user_id = ? AND revoked_at IS NULL", [time(),$id,$owner]);
            if ($table === 'trusted_devices') {
                $this->db->executeStatement('UPDATE auth_sessions SET revoked_at = ? WHERE trusted_id = ? AND user_id = ? AND revoked_at IS NULL', [time(),$id,$owner]);
            }if ($n) {
                $this->accounts->audit($owner, $table === 'auth_sessions' ? 'session.revoked' : 'device.revoked');
            }return $n === 1;
        });
    }
    public function listing(string $table, string $owner): array
    {
        if (!in_array($table, ['auth_sessions','trusted_devices'], true)) {
            throw new \InvalidArgumentException();
        }return $this->db->fetchAllAssociative("SELECT id, label, created_at, last_seen, expires_at FROM $table WHERE user_id = ? AND revoked_at IS NULL AND expires_at > ? ORDER BY last_seen DESC", [$owner,time()]);
    }
    private function label(Request $r): string
    {
        $ua = (string)$r->headers->get('User-Agent', '');
        $browser = match(true) {
            str_contains($ua, 'Edg/') => 'Microsoft Edge',str_contains($ua, 'OPR/') => 'Opera',str_contains($ua, 'Firefox/') => 'Firefox',str_contains($ua, 'Chrome/') => 'Chrome',str_contains($ua, 'Safari/') => 'Safari',default => 'Navegador'
        };
        $os = match(true) {
            str_contains($ua, 'Android') => 'Android',str_contains($ua, 'iPhone') => 'iPhone',str_contains($ua, 'iPad') => 'iPad',str_contains($ua, 'Windows') => 'Windows',str_contains($ua, 'Macintosh') => 'macOS',str_contains($ua, 'Linux') => 'Linux',default => 'dispositivo não identificado'
        };
        return $browser.' · '.$os;
    }
}

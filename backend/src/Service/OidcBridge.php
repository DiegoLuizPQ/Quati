<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

/** Internal same-origin adapter for a SimpleSAMLphp Auth Source, NOT an OAuth/OIDC implementation. */
final class OidcBridge
{
    public function __construct(private Connection $db, private Crypto $crypto, private bool $enabled)
    {
    }
    private function gate(): void
    {
        if (!$this->enabled) {
            throw new \RuntimeException('Integração OIDC ainda não habilitada para homologação.');
        }
    }
    public function begin(string $state, string $browser, ?array $client = null): string
    {
        $this->gate();
        if (!$this->token($browser) || strlen($state) > 4096) {
            throw new \InvalidArgumentException('Transação inválida.');
        }
        $request = bin2hex(random_bytes(32));
        $id = bin2hex(random_bytes(16));
        $state = json_encode(['state' => $state, 'client' => $client], JSON_THROW_ON_ERROR);
        $this->db->insert('sso_handoffs', ['id' => $id,'request_verifier' => hash('sha256', $request),'browser_verifier' => hash('sha256', $browser),'state_cipher' => $this->crypto->encrypt($state, 'sso-state:'.$id),'created_at' => time(),'expires_at' => time() + 600]);
        return $request;
    }
    public function pending(string $request, string $browser): bool
    {
        $this->gate();
        if (!$this->token($request) || !$this->token($browser)) {
            return false;
        }
        return (bool)$this->db->fetchOne('SELECT id FROM sso_handoffs WHERE request_verifier = ? AND browser_verifier = ? AND approved_at IS NULL AND consumed_at IS NULL AND expires_at > ?', [hash('sha256', $request),hash('sha256', $browser),time()]);
    }
    public function approve(string $request, string $browser, string $user, string $sessionVerifier, string $consentMode = 'explicit'): string
    {
        $this->gate();
        if (!$this->pending($request, $browser) || !$this->token($sessionVerifier)) {
            throw new \InvalidArgumentException('Transação inválida ou expirada.');
        }
        if (!in_array($consentMode, ['explicit', 'automatic'], true)) {
            throw new \InvalidArgumentException('Autorização inválida.');
        }
        $version = $this->db->fetchOne('SELECT u.security_version FROM users u JOIN auth_sessions s ON s.user_id = u.id WHERE u.id = ? AND u.status = ? AND u.verified_at IS NOT NULL AND u.cpf_cipher IS NOT NULL AND u.cpf_lookup IS NOT NULL AND s.verifier = ? AND s.revoked_at IS NULL AND s.expires_at > ? AND s.last_seen > ?', [$user,'active',hash('sha256', $sessionVerifier),time(),time() - OidcContinuityPolicy::idle()]);
        if ($version === false) {
            throw new \InvalidArgumentException('Identidade indisponível.');
        }
        $row = $this->db->fetchAssociative('SELECT id, state_cipher FROM sso_handoffs WHERE request_verifier = ? AND browser_verifier = ?', [hash('sha256', $request), hash('sha256', $browser)]);
        $data = json_decode($this->crypto->decrypt($row['state_cipher'], 'sso-state:'.$row['id']), true, 16, JSON_THROW_ON_ERROR);
        $data['consent_mode'] = $consentMode;
        $cipher = $this->crypto->encrypt(json_encode($data, JSON_THROW_ON_ERROR), 'sso-state:'.$row['id']);
        $ticket = bin2hex(random_bytes(32));
        $n = $this->db->executeStatement('UPDATE sso_handoffs SET state_cipher = ?, user_id = ?, user_version = ?, session_verifier = ?, ticket_verifier = ?, approved_at = ?, expires_at = ? WHERE request_verifier = ? AND browser_verifier = ? AND approved_at IS NULL AND expires_at > ?', [$cipher,$user,$version,hash('sha256', $sessionVerifier),hash('sha256', $ticket),time(),time() + 60,hash('sha256', $request),hash('sha256', $browser),time()]);
        if ($n !== 1) {
            throw new \InvalidArgumentException('Transação inválida.');
        }return $ticket;
    }
    public function client(string $request, string $browser): ?array
    {
        if (!$this->pending($request, $browser)) {
            return null;
        }
        $row = $this->db->fetchAssociative('SELECT id, state_cipher FROM sso_handoffs WHERE request_verifier = ? AND browser_verifier = ?', [hash('sha256', $request), hash('sha256', $browser)]);
        try {
            $data = json_decode($this->crypto->decrypt($row['state_cipher'], 'sso-state:'.$row['id']), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException|\RuntimeException) {
            return null;
        }
        return $data['client'] ?? null;
    }
    public function complete(string $request, string $ticket, string $browser, ?callable $restoreState = null): array
    {
        $this->gate();
        foreach ([$request,$ticket,$browser] as $v) {
            if (!$this->token($v)) {
                throw new \InvalidArgumentException('Transação inválida.');
            }
        }
        return $this->db->transactional(function () use ($request, $ticket, $browser, $restoreState) {
            $r = $this->db->fetchAssociative('SELECT h.*, u.email_cipher, u.name_cipher FROM sso_handoffs h JOIN users u ON u.id = h.user_id AND u.security_version = h.user_version JOIN auth_sessions s ON s.verifier = h.session_verifier AND s.user_id = h.user_id WHERE h.request_verifier = ? AND h.browser_verifier = ? AND h.ticket_verifier = ? AND h.consumed_at IS NULL AND h.approved_at IS NOT NULL AND h.expires_at > ? AND u.status = ? AND u.verified_at IS NOT NULL AND u.cpf_cipher IS NOT NULL AND u.cpf_lookup IS NOT NULL AND s.revoked_at IS NULL AND s.expires_at > ? AND s.last_seen > ?', [hash('sha256', $request),hash('sha256', $browser),hash('sha256', $ticket),time(),'active',time(),time() - OidcContinuityPolicy::idle()]);
            if (!$r || $this->db->executeStatement('UPDATE sso_handoffs SET consumed_at = ? WHERE id = ? AND consumed_at IS NULL AND expires_at > ? AND EXISTS (SELECT 1 FROM users u JOIN auth_sessions s ON s.user_id = u.id WHERE u.id = sso_handoffs.user_id AND u.security_version = sso_handoffs.user_version AND u.status = \'active\' AND u.verified_at IS NOT NULL AND u.cpf_cipher IS NOT NULL AND u.cpf_lookup IS NOT NULL AND s.verifier = sso_handoffs.session_verifier AND s.revoked_at IS NULL AND s.expires_at > ? AND s.last_seen > ?)', [time(),$r['id'],time(),time(),time() - OidcContinuityPolicy::idle()]) !== 1) {
                throw new \InvalidArgumentException('Transação inválida ou expirada.');
            }
            $data = json_decode($this->crypto->decrypt($r['state_cipher'], 'sso-state:'.$r['id']), true, 16, JSON_THROW_ON_ERROR);
            // Restore and validate the native state before committing the one-use claim.
            // A failed restoration rolls back consumed_at; completeAuth must run after this transaction.
            $restored = $restoreState !== null ? $restoreState($data['state'], $data['consent_mode'] ?? 'explicit') : null;
            return ['consentMode' => $data['consent_mode'] ?? 'explicit', 'authorizationKey' => $data['client']['request_key'] ?? null, 'restoredState' => $restored, 'authnInstant' => (int)$this->db->fetchOne('SELECT created_at FROM auth_sessions WHERE verifier = ?', [$r['session_verifier']]),'state' => $data['state'],'attributes' => ['uid' => [$r['user_id']],'quatiEmailVerified' => [true],'quatiSessionVerifier' => [$r['session_verifier']],'quatiUserVersion' => [(int)$r['user_version']]]];
        });
    }
    private function token(string $s): bool
    {
        return (bool)preg_match('/^[a-f0-9]{64}$/', $s);
    }
}

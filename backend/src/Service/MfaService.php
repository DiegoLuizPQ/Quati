<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use OTPHP\TOTP;

final class MfaService
{
    public function __construct(private Connection $db, private Crypto $crypto, private AccountService $accounts)
    {
    }
    public function newSecret(): string
    {
        return TOTP::generate()->getSecret();
    }
    public function provisioning(string $secret, string $email): string
    {
        $t = TOTP::createFromSecret($secret);
        $t->setIssuer('Quati / Goootech');
        $t->setLabel($email);
        return $t->getProvisioningUri();
    }
    public function verify(string $id, string $code): bool
    {
        $row = $this->db->fetchAssociative('SELECT totp_cipher, totp_last_step FROM users WHERE id = ?', [$id]);
        if (!$row || !$row['totp_cipher']) {
            return false;
        }
        $code = trim($code);
        if (preg_match('/^[a-f0-9]{32}$/', $code)) {
            return $this->db->executeStatement('UPDATE recovery_codes SET consumed_at = ? WHERE user_id = ? AND verifier = ? AND consumed_at IS NULL', [time(),$id,hash('sha256', $code)]) === 1;
        }
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $t = TOTP::createFromSecret($this->crypto->decrypt($row['totp_cipher'], 'totp:'.$id, true));
        foreach ([0,-30,30] as $offset) {
            $ts = time() + $offset;
            $step = intdiv($ts, 30);
            if ($step <= (int)$row['totp_last_step'] || !$t->verify($code, $ts)) {
                continue;
            }
            if ($this->db->executeStatement('UPDATE users SET totp_last_step = ? WHERE id = ? AND totp_last_step < ?', [$step,$id,$step]) === 1) {
                return true;
            }
        }return false;
    }
    public function enroll(string $id, string $secret, string $code): array
    {
        $t = TOTP::createFromSecret($secret);
        if (!preg_match('/^\d{6}$/', $code) || !$t->verify($code)) {
            throw new \InvalidArgumentException('Código inválido ou expirado.');
        }
        return $this->db->transactional(function () use ($id, $secret) {
            $this->db->update('users', ['totp_cipher' => $this->crypto->encrypt($secret, 'totp:'.$id, true),'totp_last_step' => intdiv(time(), 30)], ['id' => $id]);
            $this->accounts->credentialsChanged($id);
            $codes = $this->regenerate($id);
            $this->accounts->notify($this->db->fetchAssociative('SELECT * FROM users WHERE id = ?', [$id]), 'A verificação em duas etapas foi ativada no Quati.');
            $this->accounts->audit($id, 'user.mfa_enrolled');
            return $codes;
        });
    }
    public function regenerate(string $id): array
    {
        $this->db->delete('recovery_codes', ['user_id' => $id]);
        $codes = [];
        for ($i = 0;$i < 10;$i++) {
            $code = bin2hex(random_bytes(16));
            $codes[] = $code;
            $this->db->insert('recovery_codes', ['id' => AccountService::id(),'user_id' => $id,'verifier' => hash('sha256', $code),'created_at' => time()]);
        }return $codes;
    }
    public function disable(string $id): void
    {
        $this->db->transactional(function () use ($id) {
            if ($this->db->executeStatement('UPDATE users SET totp_cipher = NULL, totp_last_step = -1 WHERE id = ? AND google_lookup IS NULL', [$id]) !== 1) {
                throw new \InvalidArgumentException('Remova o vínculo com o Google antes de desativar o autenticador.');
            }
            $this->db->delete('recovery_codes', ['user_id' => $id]);
            $this->accounts->credentialsChanged($id);
            $this->accounts->notify($this->db->fetchAssociative('SELECT * FROM users WHERE id = ?', [$id]), 'A verificação em duas etapas foi desativada no Quati.');
            $this->accounts->audit($id, 'user.mfa_disabled');
        });
    }
}

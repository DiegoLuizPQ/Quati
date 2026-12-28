<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final class GoogleAccounts
{
    public function __construct(private Connection $db, private Crypto $crypto,
        private AccountService $accounts, private MfaService $mfa) {}

    public function resolve(array $identity): array
    {
        $email = $this->accounts->email($identity['email']);
        $subject = $this->crypto->index('oidc:google:'.$identity['sub']);
        $byEmail = $this->crypto->lookup($email);
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, email_lookup, google_lookup, status, verified_at, security_version, totp_cipher
             FROM users WHERE google_lookup = ? OR email_lookup = ?', [$subject, $byEmail]);
        $pending = ['email' => $email, 'subject' => $subject, 'expires' => time() + 300];
        if (!$rows) {
            return $pending + ['mode' => 'new'];
        }
        if (count($rows) !== 1 || !hash_equals($rows[0]['email_lookup'], $byEmail)
            || $rows[0]['status'] !== 'active' || !$rows[0]['verified_at'] || !$rows[0]['totp_cipher']) {
            throw new \DomainException();
        }
        $row = $rows[0];
        if ($row['google_lookup'] !== null && !hash_equals($row['google_lookup'], $subject)) {
            throw new \DomainException();
        }
        return $pending + ['mode' => $row['google_lookup'] === null ? 'link' : 'login',
            'id' => $row['id'], 'version' => (int)$row['security_version']];
    }

    public function withCpf(#[\SensitiveParameter] array $flow, #[\SensitiveParameter] string $value): array
    {
        if ($flow['mode'] !== 'new' || $flow['expires'] <= time() || isset($flow['cpf_cipher'])) {
            throw new \DomainException();
        }
        $cpf = Cpf::normalize($value);
        $flow['cpf_cipher'] = $this->crypto->encrypt($cpf, 'google-cpf:'.$flow['subject']);
        $flow['secret'] = $this->mfa->newSecret();
        return $flow;
    }

    // No active user, password-only login or SSO session until the OTP has been confirmed.
    public function register(#[\SensitiveParameter] array $flow, #[\SensitiveParameter] array $input): array
    {
        if ($flow['mode'] !== 'new' || $flow['expires'] <= time() || !isset($flow['cpf_cipher'], $flow['secret'])) {
            throw new \DomainException();
        }
        $cpf = Cpf::normalize($this->crypto->decrypt($flow['cpf_cipher'], 'google-cpf:'.$flow['subject']));
        $name = trim((string)($input['name'] ?? ''));
        if (mb_strlen($name) > 80) {
            throw new \InvalidArgumentException('Use até 80 caracteres no nome.');
        }
        if (($input['password'] ?? null) !== ($input['password_confirmation'] ?? '')) {
            throw new \InvalidArgumentException('As senhas precisam ser iguais.');
        }
        $hash = $this->accounts->hashPassword($this->accounts->passwordPolicy((string)($input['password'] ?? '')));
        return $this->db->transactional(function () use ($flow, $input, $cpf, $name, $hash) {
            $id = AccountService::id();
            $this->db->insert('users', [
                'id' => $id, 'status' => 'active', 'security_version' => 1, 'created_at' => time(),
                'verified_at' => time(), 'totp_last_step' => -1, 'password_hash' => $hash,
                'cpf_cipher' => $this->crypto->encrypt($cpf, 'cpf:'.$id),
                'cpf_lookup' => $this->crypto->index('cpf:'.$cpf),
                'name_cipher' => $this->crypto->encrypt($name, 'name:'.$id),
                'email_cipher' => $this->crypto->encrypt($flow['email'], 'email:'.$id),
                'email_lookup' => $this->crypto->lookup($flow['email']), 'google_lookup' => $flow['subject'],
            ]);
            $codes = $this->mfa->enroll($id, $flow['secret'], (string)($input['otp'] ?? ''));
            $this->accounts->audit($id, 'google.registered');
            return $codes;
        });
    }

    public function link(array $flow, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $otp): void
    {
        if ($flow['mode'] !== 'link' || $flow['expires'] <= time()) {
            throw new \DomainException();
        }
        $id = $flow['id'];
        $hash = $this->db->fetchOne('SELECT password_hash FROM users WHERE id = ?', [$id]);
        if (!$hash || strlen($password) > 1024 || !password_verify($this->accounts->normalizePassword($password), $hash)) {
            throw new \DomainException();
        }
        $this->db->transactional(function () use ($flow, $otp, $id) {
            $updated = $this->db->executeStatement(
                "UPDATE users SET google_lookup = ? WHERE id = ? AND security_version = ? AND email_lookup = ?
                 AND status = 'active' AND verified_at IS NOT NULL AND totp_cipher IS NOT NULL AND google_lookup IS NULL",
                [$flow['subject'], $id, $flow['version'], $this->crypto->lookup($flow['email'])]);
            if ($updated !== 1 || !$this->mfa->verify($id, $otp)) {
                throw new \DomainException();
            }
            $this->changed($id, true);
        });
    }

    public function linked(string $id): bool
    {
        return (bool)$this->db->fetchOne('SELECT google_lookup FROM users WHERE id = ?', [$id]);
    }

    public function unlink(string $id, int $version): void
    {
        $this->db->transactional(function () use ($id, $version) {
            if ($this->db->executeStatement('UPDATE users SET google_lookup = NULL WHERE id = ?
                AND security_version = ? AND google_lookup IS NOT NULL', [$id, $version]) !== 1) {
                throw new \InvalidArgumentException('Atualize a página para conferir o vínculo.');
            }
            $this->changed($id, false);
        });
    }

    private function changed(string $id, bool $linked): void
    {
        $this->accounts->credentialsChanged($id);
        $row = $this->db->fetchAssociative('SELECT * FROM users WHERE id = ?', [$id]);
        $this->accounts->notify($row, $linked ? 'Sua conta foi vinculada ao Google.' : 'O acesso pelo Google foi removido.');
        $this->accounts->audit($id, $linked ? 'google.linked' : 'google.unlinked');
    }
}

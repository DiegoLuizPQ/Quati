<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Constraints\{Email,NotCompromisedPassword};

final class AccountService
{
    public function __construct(private Connection $db, private Crypto $crypto, private string $origin, private bool $checkBreached, private SecurityEvents $events, private TransactionalEmail $emails)
    {
        if (!str_starts_with($origin, 'https://') || parse_url($origin, PHP_URL_QUERY) || parse_url($origin, PHP_URL_FRAGMENT)) {
            throw new \RuntimeException('APP_ORIGIN deve ser HTTPS.');
        }
    }
    public static function id(): string
    {
        return bin2hex(random_bytes(16));
    }
    public function normalizePassword(string $p): string
    {
        return \Normalizer::normalize($p, \Normalizer::FORM_C) ?: $p;
    }
    public function passwordPolicy(string $p): string
    {
        $p = $this->normalizePassword($p);
        if (mb_strlen($p) < 8 || mb_strlen($p) > 128) {
            throw new \InvalidArgumentException('Use uma senha de 8 a 128 caracteres. Espaços são permitidos.');
        }
        $common = ['12345678','123456789','1234567890','123456789012345','1234567890123456','password','password1','password123','passwordpassword','qwerty123','abcdefgh','11111111','87654321','senhasenha','senhasenhasenha123','quati123','quatiquatiquati123'];
        if (in_array(mb_strtolower($p), $common, true)) {
            throw new \InvalidArgumentException('Escolha uma senha menos previsível.');
        }
        try {
            if ($this->checkBreached && count(Validation::createValidator()->validate($p, new NotCompromisedPassword(skipOnError:false)))) {
                throw new \InvalidArgumentException('Escolha uma senha que não apareça em listas de vazamento.');
            }
        } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface) {
            throw new \InvalidArgumentException('A verificação de senhas está indisponível. Tente novamente em alguns minutos.');
        }
        return $p;
    }
    public function hashPassword(string $p): string
    {
        return password_hash($this->normalizePassword($p), PASSWORD_ARGON2ID, ['memory_cost' => 65536,'time_cost' => 3,'threads' => 1]);
    }
    public function rehashIfNeeded(string $id, string $oldHash, string $password): void
    {
        if (password_needs_rehash($oldHash, PASSWORD_ARGON2ID, ['memory_cost' => 65536,'time_cost' => 3,'threads' => 1])) {
            $this->db->executeStatement('UPDATE users SET password_hash = ? WHERE id = ? AND password_hash = ?', [$this->hashPassword($password),$id,$oldHash]);
        }
    }
    public function email(string $email): string
    {
        $email = $this->crypto->normalizeEmail($email);
        if (mb_strlen($email) > 254 || count(Validation::createValidator()->validate($email, new Email(mode:'html5')))) {
            throw new \InvalidArgumentException('Informe um e-mail válido.');
        }return $email;
    }
    public function register(string $email, string $password, string $name, string $cpf): void
    {
        $cpf = Cpf::normalize($cpf);
        $email = $this->email($email);
        $password = $this->passwordPolicy($password);
        if (mb_strlen($name) > 80) {
            throw new \InvalidArgumentException('O nome pode ter até 80 caracteres.');
        }
        // Hash before lookup to reduce response-time differences for duplicate accounts.
        $hash = $this->hashPassword($password);
        $lookup = $this->crypto->lookup($email);
        if ($this->db->fetchOne('SELECT id FROM users WHERE email_lookup = ?', [$lookup])) {
            return;
        }
        try {
            $this->db->transactional(function () use ($email, $hash, $lookup, $name, $cpf) {
                $id = self::id();
                $this->db->insert('users', ['id' => $id,'cpf_cipher' => $this->crypto->encrypt($cpf, 'cpf:'.$id),'cpf_lookup' => $this->crypto->index('cpf:'.$cpf),'email_cipher' => $this->crypto->encrypt($email, 'email:'.$id),'email_lookup' => $lookup,'name_cipher' => $this->crypto->encrypt(trim($name), 'name:'.$id),'password_hash' => $hash,'status' => 'active','security_version' => 1,'created_at' => time(),'totp_last_step' => -1]);
                $this->issueToken($id, 'verify', $email);
                $this->audit($id, 'user.registered');
            });
        } catch (UniqueConstraintViolationException) {/* Concurrent duplicate: same public response. */
        }
    }
    public function completeCpf(string $id, string $cpf): void
    {
        $cpf = Cpf::normalize($cpf);
        try {
            $this->db->transactional(function () use ($id, $cpf) {
                $updated = $this->db->executeStatement('UPDATE users SET cpf_cipher = ?, cpf_lookup = ? WHERE id = ? AND status = ? AND verified_at IS NOT NULL AND cpf_cipher IS NULL AND cpf_lookup IS NULL', [$this->crypto->encrypt($cpf, 'cpf:'.$id), $this->crypto->index('cpf:'.$cpf), $id, 'active']);
                if ($updated !== 1) {
                    throw new \InvalidArgumentException('Não foi possível salvar o CPF.');
                }
                $this->audit($id, 'profile.cpf_added');
            });
        } catch (UniqueConstraintViolationException) {
            throw new \InvalidArgumentException('Não foi possível usar este CPF.');
        }
    }
    public function maskedCpf(string $id): string
    {
        $cipher = $this->db->fetchOne('SELECT cpf_cipher FROM users WHERE id = ?', [$id]);
        return $cipher ? '***.***.***-'.substr($this->crypto->decrypt($cipher, 'cpf:'.$id), -2) : 'Não informado';
    }
    public function requestToken(string $email, string $purpose): void
    {
        $email = $this->email($email);
        $row = $this->db->fetchAssociative('SELECT * FROM users WHERE email_lookup = ? AND status = ?', [$this->crypto->lookup($email),'active']);
        if (!$row) {
            return;
        }
        if ($purpose === 'verify' && $row['verified_at']) {
            return;
        }
        if ($purpose === 'reset' && !$row['verified_at']) {
            $purpose = 'activate';
        }
        $this->db->transactional(fn () => $this->issueToken($row['id'], $purpose, $email));
    }
    private function issueToken(string $id, string $purpose, string $email, ?string $payload = null): void
    {
        $token = bin2hex(random_bytes(32));
        $now = time();
        $expiresAt = $now + (in_array($purpose, ['reset', 'activate'], true) ? 1800 : 3600);
        $this->db->insert('action_tokens', ['id' => self::id(),'user_id' => $id,'purpose' => $purpose,'verifier' => hash('sha256', $token),'payload' => $payload,'created_at' => $now,'expires_at' => $expiresAt]);
        $path = ['verify' => 'confirmar','reset' => 'redefinir','activate' => 'concluir-cadastro','email' => 'confirmar-email'][$purpose];
        $mail = $this->emails->action($purpose, rtrim($this->origin, '/').'/'.$path.'#token='.$token, $expiresAt);
        $this->queueMail($email, $mail['subject'], $mail['text'], $mail['html']);
    }
    public function consumeToken(string $token, string $purpose, ?string $password = null): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }
        $hash = in_array($purpose, ['reset', 'activate'], true) ? $this->hashPassword($this->passwordPolicy($password ?? '')) : null;
        try {
            return $this->db->transactional(function () use ($token, $purpose, $hash) {
                $row = $this->db->fetchAssociative('SELECT * FROM action_tokens WHERE verifier = ? AND purpose = ?', [hash('sha256', $token),$purpose]);
                if (!$row) {
                    return false;
                }
                $changed = $this->db->executeStatement('UPDATE action_tokens SET consumed_at = ? WHERE id = ? AND consumed_at IS NULL AND expires_at > ?', [time(),$row['id'],time()]);
                if ($changed !== 1) {
                    return false;
                }
                $u = $this->db->fetchAssociative('SELECT * FROM users WHERE id = ? AND status = ?', [$row['user_id'],'active']);
                if (!$u) {
                    throw new \RuntimeException('Conta indisponível.');
                }
                if ($purpose === 'verify') {
                    $this->db->executeStatement('UPDATE users SET verified_at = COALESCE(verified_at, ?) WHERE id = ?', [time(),$u['id']]);
                } elseif (in_array($purpose, ['reset', 'activate'], true)) {
                    $changes = ['password_hash' => $hash];
                    if ($purpose === 'activate') {
                        $changes['verified_at'] = $u['verified_at'] ?: time();
                    }
                    $this->db->update('users', $changes, ['id' => $u['id']]);
                    $this->credentialsChanged($u['id']);
                    $this->notify($u, 'Sua senha do Quati foi alterada. Se não reconhece esta ação, procure o suporte oficial.');
                } elseif ($purpose === 'email') {
                    $new = $this->crypto->decrypt($row['payload'], 'email-change:'.$u['id']);
                    $this->db->update('users', ['google_lookup' => null, 'email_cipher' => $this->crypto->encrypt($new, 'email:'.$u['id']),'email_lookup' => $this->crypto->lookup($new),'verified_at' => time()], ['id' => $u['id']]);
                    $this->credentialsChanged($u['id']);
                    $this->notify($u, 'O e-mail da sua conta Quati foi alterado.');
                }
                $this->audit($u['id'], 'token.'.$purpose);
                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
    public function pendingEmailChange(string $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT id, payload, expires_at FROM action_tokens WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 1', [$id, 'email']);
        if (!$row) {
            return null;
        }
        return ['id' => $row['id'], 'email' => $this->crypto->decrypt($row['payload'], 'email-change:'.$id), 'expired' => (int)$row['expires_at'] <= time()];
    }
    public function cancelEmailChange(string $id, string $requestId): bool
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $requestId)) {
            return false;
        }
        return $this->db->transactional(function () use ($id, $requestId): bool {
            $changed = $this->db->executeStatement('UPDATE action_tokens SET consumed_at = ? WHERE id = ? AND user_id = ? AND purpose = ? AND consumed_at IS NULL', [time(), $requestId, $id, 'email']);
            if ($changed !== 1) {
                return false;
            }
            $this->audit($id, 'email.change_cancelled');
            return true;
        });
    }
    public function requestEmailChange(string $id, string $newEmail): void
    {
        $newEmail = $this->email($newEmail);
        $this->db->transactional(function () use ($id, $newEmail) {
            if ($this->db->fetchOne('SELECT id FROM users WHERE email_lookup = ?', [$this->crypto->lookup($newEmail)])) {
                return;
            }
            $this->db->executeStatement('UPDATE action_tokens SET consumed_at = ? WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL', [time(),$id,'email']);
            $this->issueToken($id, 'email', $newEmail, $this->crypto->encrypt($newEmail, 'email-change:'.$id));
            $u = $this->db->fetchAssociative('SELECT * FROM users WHERE id = ?', [$id]);
            $this->notify($u, 'Foi solicitada uma alteração de e-mail na sua conta Quati.');
            $this->audit($id, 'email.change_requested');
        });
    }
    public function changePassword(string $id, string $new): void
    {
        $hash = $this->hashPassword($this->passwordPolicy($new));
        $this->db->transactional(function () use ($id, $hash) {
            $this->db->update('users', ['password_hash' => $hash], ['id' => $id]);
            $this->credentialsChanged($id);
            $this->notify($this->db->fetchAssociative('SELECT * FROM users WHERE id = ?', [$id]), 'Sua senha do Quati foi alterada.');
            $this->audit($id, 'user.credential_changed');
        });
    }
    public function credentialsChanged(string $id): void
    {
        $this->db->executeStatement('UPDATE users SET security_version = security_version + 1 WHERE id = ?', [$id]);
        foreach (['auth_sessions','trusted_devices'] as $t) {
            $this->db->executeStatement("UPDATE $t SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL", [time(),$id]);
        }
        $this->db->executeStatement('UPDATE action_tokens SET consumed_at = ? WHERE user_id = ? AND consumed_at IS NULL', [time(),$id]);
    }
    public function queueMail(string $to, string $subject, string $text, ?string $html = null): void
    {
        $id = self::id();
        $this->db->insert('mail_outbox', ['id' => $id,'payload_cipher' => $this->crypto->encrypt(json_encode(compact('to', 'subject', 'text') + ($html === null ? [] : ['html' => $html]), JSON_THROW_ON_ERROR), 'mail:'.$id),'created_at' => time(),'attempts' => 0,'lease_until' => 0]);
    }
    public function notify(array $u, string $message): void
    {
        $mail = $this->emails->security($message);
        $this->queueMail($this->crypto->decrypt($u['email_cipher'], 'email:'.$u['id']), $mail['subject'], $mail['text'], $mail['html']);
    }
    public function audit(?string $id, string $action, string $result = 'success'): void
    {
        $this->db->insert('audit_events', ['id' => self::id(),'user_id' => $id,'action' => $action,'result' => $result,'created_at' => time()]);
        $this->events->record($action, ['user_id' => $id, 'result' => $result]);
    }
}

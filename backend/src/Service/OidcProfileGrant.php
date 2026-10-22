<?php

declare(strict_types=1);

namespace App\Service;

/** Narrow administrative grant; never selects or rewrites the client secret. */
final class OidcProfileGrant
{
    private string $table;
    public function __construct(private \PDO $db, string $prefix, private TrustedOidcClients $policy)
    {
        if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) { throw new \RuntimeException('Prefixo inválido.'); }
        $this->table = $prefix.'oidc_client';
    }
    public function run(bool $apply = false): array
    {
        $rule = $this->policy->configuration()['mutum-web'] ?? null;
        if (!$rule || array_diff(OidcPersonalData::SCOPES, $rule['scopes'])) { throw new \RuntimeException('Política ausente.'); }
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT id, redirect_uri, scopes, is_enabled, is_confidential, expires_at, auth_source FROM '.$this->table.' WHERE id = ?');
            $q->execute(['mutum-web']);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if (!$row || !$row['is_enabled'] || !$row['is_confidential'] || $row['auth_source'] !== 'quati-portal' || ($row['expires_at'] && new \DateTimeImmutable($row['expires_at']) <= new \DateTimeImmutable())) { throw new \RuntimeException('Cliente incompatível.'); }
            $callbacks = json_decode($row['redirect_uri'], true, 32, JSON_THROW_ON_ERROR);
            $callbacks = is_string($callbacks) ? [$callbacks] : $callbacks;
            $scopes = json_decode($row['scopes'], true, 32, JSON_THROW_ON_ERROR);
            if (array_diff($rule['redirect_uris'], $callbacks) || array_diff($scopes, $rule['scopes']) || array_diff(['openid', 'email', 'profile'], $scopes)) { throw new \RuntimeException('Cadastro incompatível.'); }
            $target = array_values(array_unique(array_merge($scopes, OidcPersonalData::SCOPES)));
            $changed = (bool)array_diff($target, $scopes);
            if ($apply && $changed) {
                $q = $this->db->prepare('UPDATE '.$this->table.' SET scopes = ? WHERE id = ? AND scopes = ? AND redirect_uri = ? AND is_enabled = ? AND is_confidential = ? AND auth_source = ? AND (expires_at = ? OR (expires_at IS NULL AND ? IS NULL))');
                $q->execute([json_encode($target, JSON_THROW_ON_ERROR), 'mutum-web', $row['scopes'], $row['redirect_uri'], $row['is_enabled'], $row['is_confidential'], $row['auth_source'], $row['expires_at'], $row['expires_at']]);
                if ($q->rowCount() !== 1) { throw new \RuntimeException('Cadastro alterado durante a revisão.'); }
            }
            $this->db->commit();
            return ['mode' => $apply ? 'apply' : 'read_only', 'client_id' => 'mutum-web', 'redirect_uris' => $rule['redirect_uris'], 'previous_scopes' => $scopes, 'authorized_scopes' => $apply ? $target : $scopes, 'target_scopes' => $target, 'change_needed' => $changed, 'changed' => $apply && $changed];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            throw $e;
        }
    }
}

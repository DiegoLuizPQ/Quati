<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final class OidcSessionGuard
{
    public function __construct(private Connection $db)
    {
    }
    public function valid(array $attributes, bool $lock = false): bool
    {
        $id = $attributes['uid'][0] ?? '';
        $verifier = $attributes['quatiSessionVerifier'][0] ?? '';
        $version = $attributes['quatiUserVersion'][0] ?? 0;
        return (bool)$this->db->fetchOne('SELECT s.id FROM auth_sessions s JOIN users u ON u.id = s.user_id WHERE s.user_id = ? AND s.verifier = ? AND s.revoked_at IS NULL AND s.expires_at > ? AND s.last_seen > ? AND u.status = ? AND u.verified_at IS NOT NULL AND u.cpf_cipher IS NOT NULL AND u.cpf_lookup IS NOT NULL AND u.security_version = ?'.($lock && !($this->db->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\SQLitePlatform) ? ' FOR UPDATE' : ''), [$id,$verifier,time(),time() - OidcContinuityPolicy::idle(),'active',$version]);
    }
}

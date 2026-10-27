<?php

declare(strict_types=1);

namespace App\Service;

/** Explicit rollout gate. Never inferred from a browser parameter or a client name. */
final class OidcContinuityPolicy
{
    public const SCOPE = 'goootech:session';
    public static function enabled(): bool
    {
        return (string)($_SERVER['QUATI_OIDC_CONTINUITY'] ?? getenv('QUATI_OIDC_CONTINUITY') ?: '') === '1';
    }
    public static function idle(): int
    {
        return self::enabled() ? 3600 : 1800;
    }
    public static function scopes(): array
    {
        return self::enabled() ? [self::SCOPE] : [];
    }
}

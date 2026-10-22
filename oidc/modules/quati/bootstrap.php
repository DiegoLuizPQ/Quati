<?php

declare(strict_types=1);
use App\Service\{Crypto,DatabaseFactory,OidcBridge};

// This module is copied into SSP; locate the repository through explicit environment configuration.
$root = dirname(__DIR__, 6); // overwritten by QUATI_ROOT when installed outside the standard vendor tree
$root = getenv('QUATI_ROOT') ?: $root;
if (!is_file($root.'/.env')) {
    throw new \RuntimeException('Configuração Quati ausente.');
}
require $root.'/config/environment.php';
$get = static fn (string $k): string => (string)($_SERVER[$k] ?? $_ENV[$k] ?? getenv($k) ?: '');
if ($get('SSO_ENABLED') !== '1') {
    throw new \RuntimeException('OIDC indisponível até habilitação da PoC.');
}
$crypto = new Crypto(json_decode($get('DATA_KEYS'), true, 8, JSON_THROW_ON_ERROR), $get('DATA_ACTIVE_KEY'), json_decode($get('MFA_KEYS'), true, 8, JSON_THROW_ON_ERROR), $get('MFA_ACTIVE_KEY'), $get('EMAIL_INDEX_KEY'));
$db = DatabaseFactory::connect($get('DATABASE_URL'));
$operationalLogger = new class () extends \Psr\Log\AbstractLogger {
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        // The journal itself logs only fixed operational failures through this fallback.
        error_log('quati.oidc.diagnostic_unavailable');
    }
};
$diagnostics = new \App\Service\OidcDiagnostics($crypto, new \App\Service\SecurityEvents($db, $crypto, $operationalLogger, $root.'/var/private/security'));
return ['root' => $root, 'crypto' => $crypto, 'trusted' => \App\Service\TrustedOidcClients::fromFile($root.'/config/oidc-trusted-clients.php'), 'diagnostics' => $diagnostics, 'bridge' => new OidcBridge($db, $crypto, true),'db' => $db,'origin' => rtrim($get('APP_ORIGIN'), '/')];

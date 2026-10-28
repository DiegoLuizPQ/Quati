<?php

declare(strict_types=1);
use SimpleSAML\Module\oidc\ModuleConfig;

$origin = rtrim((string)($_SERVER['APP_ORIGIN'] ?? getenv('APP_ORIGIN')), '/');
$config = [
 ModuleConfig::OPTION_ISSUER => $origin,
 ModuleConfig::OPTION_AUTH_SOURCE => 'quati-portal',
 ModuleConfig::OPTION_AUTH_USER_IDENTIFIER_ATTRIBUTE => 'uid',
 ModuleConfig::OPTION_PKI_PRIVATE_KEY_FILENAME => 'oidc_module.key',
 ModuleConfig::OPTION_PKI_CERTIFICATE_FILENAME => 'oidc_module.crt',
 ModuleConfig::OPTION_TOKEN_AUTHORIZATION_CODE_TTL => 'PT1M',
 ModuleConfig::OPTION_TOKEN_ACCESS_TOKEN_TTL => 'PT5M',
 ModuleConfig::OPTION_TOKEN_REFRESH_TOKEN_TTL => 'PT5M',
 ModuleConfig::OPTION_AUTH_SAML_TO_OIDC_TRANSLATE_TABLE => [
  'sub' => ['uid'],'name' => [],'email' => [],'email_verified' => ['type' => 'bool','attributes' => ['quatiEmailVerified']],
  'preferred_username' => [],'address' => [],'phone_number' => [],'phone_number_verified' => [],'given_name' => [],'family_name' => [],
 ],
 ModuleConfig::OPTION_AUTH_CUSTOM_SCOPES => [
  'goootech:cpf' => ['description' => 'CPF cadastrado, sem verificação documental', 'claims' => []],
  'goootech:avatar' => ['description' => 'Foto do perfil', 'claims' => []],
 ],
 ModuleConfig::OPTION_AUTH_PROCESSING_FILTERS => [10 => ['class' => 'quati:OidcPolicy']],
 ModuleConfig::OPTION_ADMIN_UI_PERMISSIONS => ['attribute' => 'eduPersonEntitlement','client' => []],
 ModuleConfig::OPTION_FEDERATION_ENABLED => false,
];

if (\App\Service\OidcContinuityPolicy::enabled()) {
    $config[ModuleConfig::OPTION_AUTH_CUSTOM_SCOPES]['goootech:session'] = ['description' => 'Continuidade de sessão Goootech', 'claims' => []];
    $config[ModuleConfig::OPTION_PROTOCOL_CACHE_ADAPTER] = null;
}

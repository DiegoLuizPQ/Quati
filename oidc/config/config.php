<?php

declare(strict_types=1);
$root = dirname(__DIR__, 2);
require $root.'/config/environment.php';
$env = static fn (string $k): string => (string)($_SERVER[$k] ?? $_ENV[$k] ?? getenv($k) ?: '');
if ($env('SSO_ENABLED') !== '1') {
    throw new \RuntimeException('OIDC desabilitado para homologação.');
}
if (strlen($env('SSP_SECRET_SALT')) < 32 || str_contains($env('SSP_SECRET_SALT'), 'REPLACE')) {
    throw new \RuntimeException('Configure um salt aleatório exclusivo do OP.');
}
$base = $root.'/oidc/vendor/simplesamlphp/simplesamlphp';
require $base.'/config/config.php.dist';
$origin = rtrim($env('APP_ORIGIN'), '/');
if (str_starts_with($env('OIDC_DATABASE_DSN'), 'mysql:') && !preg_match('/host=(localhost|127\.0\.0\.1|\[?::1\]?)(;|$)/', $env('OIDC_DATABASE_DSN')) && $env('MYSQL_SSL_CA') === '') {
    throw new \RuntimeException('MySQL remoto OIDC exige CA confiável.');
}
$config = array_replace($config, [
 'baseurlpath' => $origin.'/oidc/', 'secretsalt' => $env('SSP_SECRET_SALT'),'auth.adminpassword' => $env('SSP_ADMIN_PASSWORD_HASH'),
 'technicalcontact_name' => 'Goootech','technicalcontact_email' => 'conta@goootech.net',
 'cachedir' => $root.'/oidc/var/cache','loggingdir' => $root.'/oidc/var/log','datadir' => $root.'/oidc/var/data','certdir' => $root.'/oidc/var/cert/',
 'logging.level' => \SimpleSAML\Logger::WARNING,'logging.handler' => 'file',
 'session.cookie.name' => '__Host-quati_op','session.cookie.secure' => true,'session.cookie.samesite' => 'Lax','session.cookie.path' => '/','session.cookie.domain' => '','session.duration' => \App\Service\OidcContinuityPolicy::idle(),
 'session.phpsession.cookiename' => '__Host-quati_op_php','session.phpsession.savepath' => $root.'/oidc/var/sessions',
 'trusted.url.domains' => [parse_url($origin, PHP_URL_HOST)],'trusted.url.regex' => false,
 'database.dsn' => $env('OIDC_DATABASE_DSN'),'database.username' => $env('OIDC_DATABASE_USER'),'database.password' => $env('OIDC_DATABASE_PASSWORD'),
 'module.enable' => ['core' => true,'admin' => false,'saml' => false,'exampleauth' => false,'oidc' => true,'quati' => true],
 'showerrors' => false,'errorreporting' => false,
]);

if ($env('MYSQL_SSL_CA') !== '') {
    $config['database.driver_options'] = [PDO::MYSQL_ATTR_SSL_CA => $env('MYSQL_SSL_CA'),PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true];
}

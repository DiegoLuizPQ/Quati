<?php

declare(strict_types=1);
// PHP SAPIs differ in whether process variables appear in $_SERVER/$_ENV.
// Import only application configuration, never request headers or arbitrary process state.
foreach (['GOOGLE_ENABLED','GOOGLE_CLIENT_ID','GOOGLE_CLIENT_SECRET','APP_ENV','APP_DEBUG','APP_SECRET','APP_ORIGIN','DATABASE_URL','MYSQL_SSL_CA','DATA_KEYS','DATA_ACTIVE_KEY','MFA_KEYS','MFA_ACTIVE_KEY','EMAIL_INDEX_KEY','MAILER_DSN','MAIL_FROM','CHECK_BREACHED_PASSWORDS','SSO_ENABLED','QUATI_OIDC_CONTINUITY','SSP_SECRET_SALT','SSP_ADMIN_PASSWORD_HASH','OIDC_DATABASE_DSN','OIDC_DATABASE_USER','OIDC_DATABASE_PASSWORD'] as $key) {
    $value = getenv($key);
    if ($value !== false && !isset($_SERVER[$key]) && !isset($_ENV[$key])) {
        $_SERVER[$key] = $_ENV[$key] = $value;
    }
}
if (is_file(dirname(__DIR__).'/.env')) {
    (new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

<?php

declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$testDb = getenv('QUATI_TEST_MYSQL_URL');
if ($testDb && (!str_starts_with($testDb, 'mysql://') || !str_contains($testDb, '127.0.0.1') || !preg_match('~/quati_test[a-z0-9_]*(?:\?|$)~', $testDb))) {
    throw new RuntimeException('Banco de testes MySQL inválido.');
}
$testFile = dirname(__DIR__).'/var/phpunit-'.bin2hex(random_bytes(12)).'.sqlite';
$env = ['QUATI_TEST_RUN_ID' => bin2hex(random_bytes(8)), 'SSO_ENABLED' => '1','APP_ENV' => 'test','APP_DEBUG' => '1','KERNEL_CLASS' => App\Kernel::class,'APP_SECRET' => bin2hex(random_bytes(32)),'APP_ORIGIN' => 'https://auth.quati.test','DATABASE_URL' => $testDb ?: 'sqlite:///'.$testFile,'DATA_KEYS' => json_encode(['v1' => base64_encode(random_bytes(32))]),'DATA_ACTIVE_KEY' => 'v1','MFA_KEYS' => json_encode(['v1' => base64_encode(random_bytes(32))]),'MFA_ACTIVE_KEY' => 'v1','EMAIL_INDEX_KEY' => base64_encode(random_bytes(32)),'MAILER_DSN' => 'null://null','MAIL_FROM' => 'account@quati.test','CHECK_BREACHED_PASSWORDS' => '0'];
foreach ($env as $k => $v) {
    $_ENV[$k] = $_SERVER[$k] = $v;
    putenv($k.'='.$v);
}
register_shutdown_function(function () use ($testFile) {
    foreach (glob($testFile.'*') as $p) {
        @unlink($p);
    }
});

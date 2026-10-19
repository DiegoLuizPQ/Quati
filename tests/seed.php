<?php

declare(strict_types=1);
if (getenv('APP_ENV') !== 'dev' || getenv('APP_ORIGIN') !== 'https://localhost:18443') {
    fwrite(STDERR, "Fixtures limitadas ao harness local de teste.\n");
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$kernel = new App\Kernel('dev', false);
$kernel->boot();
$container = $kernel->getContainer();
// Use kernel HTTP to populate services only through a test-only public service locator.
$db = App\Service\DatabaseFactory::connect(getenv('DATABASE_URL'));
$crypto = new App\Service\Crypto(json_decode(getenv('DATA_KEYS'), true), 'v1', json_decode(getenv('MFA_KEYS'), true), 'v1', getenv('EMAIL_INDEX_KEY'));
$accounts = new App\Service\AccountService($db, $crypto, 'https://localhost:18443', false);
$accounts->register('claudio@example.test', 'minha frase longa e segura 2026', 'Cláudio');
$db->executeStatement('UPDATE users SET verified_at = ?', [time()]);
echo "Fixtures locais criadas.\n";

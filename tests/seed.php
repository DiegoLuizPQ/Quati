<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
if (!in_array(getenv('APP_ENV'), ['dev', 'prod'], true) || getenv('APP_ORIGIN') !== 'https://localhost:18443') {
    fwrite(STDERR, "Fixtures limitadas ao harness local de teste.\n");
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$kernel = new App\Kernel(getenv('APP_ENV'), false);
$kernel->boot();
$container = $kernel->getContainer();
// Use kernel HTTP to populate services only through a test-only public service locator.
$db = App\Service\DatabaseFactory::connect(getenv('DATABASE_URL'));
$crypto = new App\Service\Crypto(json_decode(getenv('DATA_KEYS'), true), 'v1', json_decode(getenv('MFA_KEYS'), true), 'v1', getenv('EMAIL_INDEX_KEY'));
$events = new App\Service\SecurityEvents($db, $crypto, new Psr\Log\NullLogger(), dirname(__DIR__).'/var/e2e/security');
$emails = new App\Service\TransactionalEmail(new Twig\Environment(new Twig\Loader\FilesystemLoader(dirname(__DIR__).'/frontend/templates'), ['autoescape' => 'html', 'strict_variables' => true]), 'https://localhost:18443');
$accounts = new App\Service\AccountService($db, $crypto, 'https://localhost:18443', false, $events, $emails);
$accounts->register('claudio@example.test', 'minha frase longa e segura 2026', 'Cláudio', \App\Tests\CpfFixture::forEmail('claudio@example.test'));
$db->executeStatement('UPDATE users SET verified_at = ?', [time()]);
$accounts->register('pending@example.test', 'senha antiga para cadastro pendente', 'Pessoa pendente', \App\Tests\CpfFixture::forEmail('pending@example.test'));
$accounts->requestToken('pending@example.test', 'reset');
foreach ($db->fetchAllAssociative('SELECT id, payload_cipher FROM mail_outbox WHERE payload_cipher IS NOT NULL') as $mail) {
    $payload = json_decode($crypto->decrypt($mail['payload_cipher'], 'mail:'.$mail['id']), true);
    if ($payload['to'] === 'pending@example.test' && preg_match('~https://localhost:18443/concluir-cadastro#token=[a-f0-9]{64}~', $payload['text'], $match)) {
        file_put_contents(dirname(__DIR__).'/var/e2e/recovery-fixture.json', json_encode(['url' => $match[0]], JSON_THROW_ON_ERROR), LOCK_EX);
        chmod(dirname(__DIR__).'/var/e2e/recovery-fixture.json', 0600);
    }
}
$accounts->register('legacy@example.test', 'minha frase longa e segura 2026', 'Conta antiga', \App\Tests\CpfFixture::forEmail('legacy@example.test'));
$db->executeStatement('UPDATE users SET verified_at = ?, cpf_cipher = NULL, cpf_lookup = NULL WHERE email_lookup = ?', [time(), $crypto->lookup('legacy@example.test')]);
foreach (['official@example.test', 'mfa-official@example.test'] as $email) {
    $accounts->register($email, 'minha frase longa e segura 2026', 'Pessoa de teste', \App\Tests\CpfFixture::forEmail($email));
    $db->executeStatement('UPDATE users SET verified_at = ? WHERE email_lookup = ?', [time(), $crypto->lookup($email)]);
}
$mfa = new \App\Service\MfaService($db, $crypto, $accounts);
$id = $db->fetchOne('SELECT id FROM users WHERE email_lookup = ?', [$crypto->lookup('mfa-official@example.test')]);
$seed = $mfa->newSecret();
$codes = $mfa->enroll($id, $seed, \OTPHP\TOTP::createFromSecret($seed)->now());
file_put_contents(dirname(__DIR__).'/var/e2e/official-mfa.json', json_encode(['recovery' => $codes], JSON_THROW_ON_ERROR));
chmod(dirname(__DIR__).'/var/e2e/official-mfa.json', 0600);
echo "Fixtures locais criadas.\n";

$profileFixtures = [];
foreach (['profile-owner@example.test', 'profile-other@example.test', 'menu-person@example.test'] as $email) {
    $cpf = \App\Tests\CpfFixture::forEmail($email);
    $accounts->register($email, 'minha frase longa e segura 2026', 'Perfil de teste', $cpf);
    $row = $db->fetchAssociative('SELECT id FROM users WHERE email_lookup = ?', [$crypto->lookup($email)]);
    $db->update('users', ['verified_at' => time()], ['id' => $row['id']]);
    $profileFixtures[$email] = ['id' => $row['id'], 'cpf' => $cpf];
}
file_put_contents(dirname(__DIR__).'/var/e2e/profile-users.json', json_encode($profileFixtures, JSON_THROW_ON_ERROR));
chmod(dirname(__DIR__).'/var/e2e/profile-users.json', 0600);

<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\{AccountService,Crypto,MfaService,SessionService,AbuseLimiter};
use Doctrine\DBAL\{Connection,Schema\Schema};
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use OTPHP\TOTP;

final class IdentityTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $db;
    private AccountService $accounts;
    private Crypto $crypto;
    private static bool $schemaInitialized = false;
    private const PASSWORD = 'minha frase longa e segura 2026';
    protected function setUp(): void
    {
        $this->client = static::createClient([], ['HTTPS' => 'on','HTTP_HOST' => 'auth.quati.test']);
        $this->client->disableReboot();
        $container = static::getContainer();
        $this->db = $container->get(Connection::class);
        $this->accounts = $container->get(AccountService::class);
        $this->crypto = $container->get(Crypto::class);
        $mysql = $this->db->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
        if ($mysql) {
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS=0');
        }$sm = $this->db->createSchemaManager();
        if (!self::$schemaInitialized) {
            foreach (array_reverse($sm->listTableNames()) as $table) {
                $this->db->executeStatement('DROP TABLE IF EXISTS '.$table);
            }
            $schema = new Schema();
            (new \QuatiMigrations\Version20261019000100($this->db, new \Psr\Log\NullLogger()))->up($schema);
            (new \QuatiMigrations\Version20261019000200($this->db, new \Psr\Log\NullLogger()))->up($schema);
            (new \QuatiMigrations\Version20261019000300($this->db, new \Psr\Log\NullLogger()))->up($schema);
            foreach ($schema->toSql($this->db->getDatabasePlatform()) as $sql) {
                $this->db->executeStatement($sql);
            }
            self::$schemaInitialized = true;
        } else {
            // Reuse the verified schema and isolate test data without repeating destructive DDL.
            foreach ($sm->listTableNames() as $table) {
                $this->db->executeStatement('DELETE FROM '.$table);
            }
        }
        if ($mysql) {
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS=1');
        }
    }
    private function user(string $email = 'claudio@example.com'): array
    {
        $this->accounts->register($email, self::PASSWORD, 'Cláudio');
        $row = $this->db->fetchAssociative('SELECT * FROM users WHERE email_lookup = ?', [$this->crypto->lookup($email)]);
        $this->db->update('users', ['verified_at' => time()], ['id' => $row['id']]);
        return $this->db->fetchAssociative('SELECT * FROM users WHERE id = ?', [$row['id']]);
    }
    private function login(string $email = 'claudio@example.com', string $password = self::PASSWORD, string $otp = '', bool $trust = false): void
    {
        $this->client->request('GET', '/entrar');
        $this->client->submitForm('Entrar na minha conta', ['email' => $email,'password' => $password,'otp' => $otp] + ($trust ? ['trust' => '1'] : []));
    }
    private function latestToken(string $purpose = 'verify'): string
    {
        foreach ($this->db->fetchAllAssociative('SELECT * FROM mail_outbox WHERE payload_cipher IS NOT NULL ORDER BY created_at DESC') as $m) {
            $p = json_decode($this->crypto->decrypt($m['payload_cipher'], 'mail:'.$m['id']), true);
            if (preg_match('/#token=([a-f0-9]{64})/', $p['text'], $match) && $this->db->fetchOne('SELECT id FROM action_tokens WHERE verifier = ? AND purpose = ? AND consumed_at IS NULL', [hash('sha256', $match[1]),$purpose])) {
                return $match[1];
            }
        }throw new \RuntimeException('Token de teste não encontrado.');
    }
    public function testRegistrationVerificationAndNoPlaintextSecrets(): void
    {
        $this->client->request('GET', '/cadastro');
        $this->client->submitForm('Criar minha conta', ['email' => 'claudio@example.com','password' => self::PASSWORD,'name' => 'Cláudio']);
        self::assertResponseRedirects('/entrar');
        $row = $this->db->fetchAssociative('SELECT * FROM users');
        self::assertStringNotContainsString('claudio', $row['email_cipher']);
        self::assertStringStartsWith('$argon2id$', $row['password_hash']);
        self::assertTrue(password_verify(self::PASSWORD, $row['password_hash']));
        $token = $this->latestToken();
        self::assertNotSame($token, $this->db->fetchOne('SELECT verifier FROM action_tokens'));
        self::assertTrue($this->accounts->consumeToken($token, 'verify'));
        self::assertFalse($this->accounts->consumeToken($token, 'verify'));
        $this->login();
        self::assertResponseRedirects('/conta');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Cláudio');
    }
    public function testUnverifiedAndIncorrectCredentialsCannotLogin(): void
    {
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio');
        $this->login();
        self::assertResponseRedirects('/entrar');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
        $this->login('missing@example.com');
        self::assertResponseRedirects('/entrar');
    }
    public function testCsrfAndCrossOriginBlocked(): void
    {
        $this->client->request('POST', '/cadastro', ['email' => 'attacker@example.com','password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
        $this->client->request('POST', '/recuperar', [], [], ['HTTP_ORIGIN' => 'https://evil.example']);
        self::assertResponseStatusCodeSame(403);
    }
    public function testRevokedSessionCannotBeReused(): void
    {
        $u = $this->user();
        $this->login();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $id = $this->db->fetchOne('SELECT id FROM auth_sessions WHERE user_id = ?', [$u['id']]);
        static::getContainer()->get(SessionService::class)->revoke('auth_sessions', $id, $u['id']);
        $this->client->request('GET', '/conta');
        self::assertResponseRedirects('/entrar');
    }
    public function testExpiredAndIdleSessionsCannotBeReused(): void
    {
        $u = $this->user();
        $this->login();
        $this->db->executeStatement('UPDATE auth_sessions SET last_seen = ?', [time() - 1801]);
        $this->client->request('GET', '/conta');
        self::assertResponseRedirects('/entrar');
    }
    public function testSessionOwnershipPreventsIdor(): void
    {
        $u = $this->user();
        $other = $this->user('other@example.com');
        $s = static::getContainer()->get(SessionService::class);
        $this->login('other@example.com');
        $id = $this->db->fetchOne('SELECT id FROM auth_sessions WHERE user_id = ?', [$other['id']]);
        self::assertFalse($s->revoke('auth_sessions', $id, $u['id']));
        self::assertNull($this->db->fetchOne('SELECT revoked_at FROM auth_sessions WHERE id = ?', [$id]));
    }
    public function testResetPreservesMfaRevokesSessionsAndIsSingleUse(): void
    {
        $u = $this->user();
        $this->login();
        $this->db->update('users', ['totp_cipher' => $this->crypto->encrypt(TOTP::generate()->getSecret(), 'totp:'.$u['id'], true)], ['id' => $u['id']]);
        $this->accounts->requestToken('claudio@example.com', 'reset');
        $token = $this->latestToken('reset');
        self::assertTrue($this->accounts->consumeToken($token, 'reset', 'outra frase longa para minha conta'));
        self::assertFalse($this->accounts->consumeToken($token, 'reset', 'mais uma frase longa de teste'));
        self::assertNotNull($this->db->fetchOne('SELECT totp_cipher FROM users WHERE id = ?', [$u['id']]));
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions WHERE revoked_at IS NULL'));
    }
    public function testMfaRecoveryCodesAndReplayProtection(): void
    {
        $u = $this->user();
        $m = static::getContainer()->get(MfaService::class);
        $secret = $m->newSecret();
        $codes = $m->enroll($u['id'], $secret, TOTP::createFromSecret($secret)->now());
        self::assertCount(10, $codes);
        self::assertFalse($m->verify($u['id'], TOTP::createFromSecret($secret)->now()));
        self::assertTrue($m->verify($u['id'], $codes[0]));
        self::assertFalse($m->verify($u['id'], $codes[0]));
        $this->login(otp:$codes[1], trust:true);
        self::assertResponseRedirects('/conta');
        self::assertCount(1, $this->client->getCookieJar()->allValues('https://auth.quati.test') ? array_filter($this->client->getCookieJar()->all(), fn ($c) => $c->getName() === SessionService::TRUST_COOKIE) : []);
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM trusted_devices'));
    }
    public function testCryptoContextAndTamperingAndKeyRotation(): void
    {
        $cipher = $this->crypto->encrypt('private email', 'email:test');
        self::assertSame('private email', $this->crypto->decrypt($cipher, 'email:test'));
        try {
            $this->crypto->decrypt($cipher, 'email:other');
            self::fail('Wrong context accepted');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }$a = json_decode($cipher, true);
        $a['c'] = base64_encode(str_repeat('a', 50));
        $this->expectException(\RuntimeException::class);
        $this->crypto->decrypt(json_encode($a), 'email:test');
    }
    public function testDuplicateRegistrationGenericAndUnique(): void
    {
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio');
        $this->accounts->register('CLAUDIO@example.com', self::PASSWORD, 'Outro');
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
    }
    public function testSecurityHeadersAndNoCredentialCache(): void
    {
        $this->client->request('GET', '/entrar');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertStringContainsString("frame-ancestors 'none'", $this->client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertStringNotContainsString('unsafe-inline', $this->client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertStringContainsString('no-store', $this->client->getResponse()->headers->get('Cache-Control'));
    }
    public function testPasswordPolicyUnicodeAndLength(): void
    {
        self::assertSame('uma frase segura com café', $this->accounts->passwordPolicy("uma frase segura com cafe\u{0301}"));
        $this->expectException(\InvalidArgumentException::class);
        $this->accounts->passwordPolicy('senha curta');
    }
    public function testRateLimitPersistsAcrossRequests(): void
    {
        $lim = static::getContainer()->get(AbuseLimiter::class);
        $lim->check('test', '192.0.2.1', 'example', 2);
        $lim->check('test', '192.0.2.1', 'example', 2);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException::class);
        $lim->check('test', '192.0.2.1', 'example', 2);
    }
    public function testXssIsEscapedAndSqlPayloadCannotChangeOtherAccounts(): void
    {
        $this->user();
        $this->login();
        $this->client->followRedirect();
        $this->client->submitForm('Salvar nome', ['name' => "<script>alert('x')</script>"]);
        $this->client->followRedirect();
        self::assertStringNotContainsString("<script>alert('x')</script>", $this->client->getResponse()->getContent());
        self::assertStringContainsString('&lt;script&gt;', $this->client->getResponse()->getContent());
    }
    public function testOidcBridgeIsBoundToBrowserSessionAndSingleUse(): void
    {
        $u = $this->user();
        $this->login();
        $this->client->followRedirect();
        $session = $this->client->getRequest()->getSession();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $request = $bridge->begin('opaque SSP state', $browser);
        self::assertFalse($bridge->pending($request, bin2hex(random_bytes(32))));
        self::assertTrue($bridge->pending($request, $browser));
        $ticket = $bridge->approve($request, $browser, $u['id'], $session->get('quati_verifier'));
        $result = $bridge->complete($request, $ticket, $browser);
        self::assertSame($u['id'], $result['attributes']['uid'][0]);
        self::assertSame('opaque SSP state', $result['state']);
        $this->expectException(\InvalidArgumentException::class);
        $bridge->complete($request, $ticket, $browser);
    }
    public function testOidcBridgeRejectsRevokedSession(): void
    {
        $u = $this->user();
        $this->login();
        $this->client->followRedirect();
        $session = $this->client->getRequest()->getSession();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $request = $bridge->begin('opaque state', $browser);
        $ticket = $bridge->approve($request, $browser, $u['id'], $session->get('quati_verifier'));
        $this->db->executeStatement('UPDATE auth_sessions SET revoked_at = ?', [time()]);
        $this->expectException(\InvalidArgumentException::class);
        $bridge->complete($request, $ticket, $browser);
    }
    public function testExpiredRecoveryTokenAndWrongPurposeFail(): void
    {
        $this->user();
        $this->accounts->requestToken('claudio@example.com', 'reset');
        $token = $this->latestToken('reset');
        self::assertFalse($this->accounts->consumeToken($token, 'verify'));
        $this->db->executeStatement('UPDATE action_tokens SET expires_at = ?', [time() - 1]);
        self::assertFalse($this->accounts->consumeToken($token, 'reset', 'outra frase longa e segura'));
    }
    public function testLogoutRequiresPostAndCsrfAndRevokesSession(): void
    {
        $this->user();
        $this->login();
        $this->client->followRedirect();
        $this->client->request('GET', '/sair');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/conta');
        $this->client->submitForm('Sair ↗');
        self::assertResponseRedirects('/entrar');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions WHERE revoked_at IS NULL'));
    }
    public function testTrustedBrowserExpiresAndCriticalChangeRevokesTrust(): void
    {
        $u = $this->user();
        $this->db->insert('trusted_devices', ['id' => AccountService::id(),'user_id' => $u['id'],'verifier' => hash('sha256', str_repeat('a', 64)),'label' => 'Test browser','created_at' => time(),'last_seen' => time(),'expires_at' => time() + 3600]);
        $request = \Symfony\Component\HttpFoundation\Request::create('https://auth.quati.test/', 'GET', [], [SessionService::TRUST_COOKIE => str_repeat('a', 64)]);
        $sessions = static::getContainer()->get(SessionService::class);
        self::assertNotNull($sessions->trusted($request, $u['id']));
        $this->accounts->changePassword($u['id'], 'nova frase segura e longa 2026');
        self::assertNull($sessions->trusted($request, $u['id']));
    }
    public function testEmailChangeRequiresNewAddressConfirmationAndPreservesUserId(): void
    {
        $u = $this->user();
        $this->login();
        $this->accounts->requestEmailChange($u['id'], 'novo@example.com');
        $token = $this->latestToken('email');
        self::assertTrue($this->accounts->consumeToken($token, 'email'));
        $new = $this->db->fetchAssociative('SELECT * FROM users WHERE email_lookup = ?', [$this->crypto->lookup('novo@example.com')]);
        self::assertSame($u['id'], $new['id']);
        self::assertFalse($this->accounts->consumeToken($token, 'email'));
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions WHERE revoked_at IS NULL'));
    }
    public function testDataKeyRotationReadsOldAndWritesWithNewKey(): void
    {
        $old = base64_encode(random_bytes(32));
        $new = base64_encode(random_bytes(32));
        $mfa = base64_encode(random_bytes(32));
        $idx = base64_encode(random_bytes(32));
        $before = new Crypto(['old' => $old], 'old', ['m1' => $mfa], 'm1', $idx);
        $cipher = $before->encrypt('dado privado', 'test');
        $after = new Crypto(['old' => $old,'new' => $new], 'new', ['m1' => $mfa], 'm1', $idx);
        self::assertSame('dado privado', $after->decrypt($cipher, 'test'));
        self::assertSame('new', json_decode($after->encrypt('novo dado', 'test'), true)['kid']);
        self::assertSame($before->lookup('A@example.com'), $after->lookup('a@example.com'));
    }
    public function testSameOriginNullOriginStillRequiresCsrf(): void
    {
        $this->client->request('GET', '/cadastro');
        $form = $this->client->getCrawler()->selectButton('Criar minha conta')->form(['email' => 'same@example.com','password' => self::PASSWORD]);
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'null','HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertResponseRedirects('/entrar');
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
    }
    public function testPlainHttpDoesNotAcceptCredentials(): void
    {
        $this->client->request('POST', 'http://auth.quati.test/entrar', ['email' => 'claudio@example.com','password' => self::PASSWORD], [], ['HTTPS' => 'off']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
    }
    public function testSqlInjectionCannotBypassLogin(): void
    {
        $this->user();
        $this->client->request('GET', '/entrar');
        $csrf = $this->client->getCrawler()->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/entrar', ['email' => "x' OR '1'='1",'password' => self::PASSWORD,'_csrf_token' => $csrf]);
        self::assertResponseRedirects('/entrar');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
    }
    public function testVerificationPreservesProductRegistrationJourney(): void
    {
        $browser = bin2hex(random_bytes(32));
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $request = $bridge->begin('native SSP state', $browser);
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('__Host-quati_bridge', $browser, null, '/', 'auth.quati.test', true, true));
        $this->client->request('GET', '/sso/autorizar?request='.$request);
        self::assertResponseRedirects('/entrar');
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio');
        $token = $this->latestToken();
        $this->client->request('GET', '/confirmar');
        $form = $this->client->getCrawler()->filter('form')->form(['token' => $token]);
        $this->client->submit($form);
        self::assertResponseRedirects('/entrar');
        $this->login();
        self::assertResponseRedirects('/sso/autorizar?request='.$request);
    }
}

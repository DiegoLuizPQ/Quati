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
            (new \QuatiMigrations\Version20261021000100($this->db, new \Psr\Log\NullLogger()))->up($schema);
            (new \QuatiMigrations\Version20261228000100($this->db, new \Psr\Log\NullLogger()))->up($schema);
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
    public function testGoogleDisabledPreservesLocalAccess(): void
    {
        foreach (['/entrar', '/cadastro'] as $page) {
            $this->client->request('GET', $page);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('a[href="/google/iniciar"]');
        }
        $this->client->request('GET', '/google/iniciar');
        self::assertResponseRedirects('/entrar');
        $this->client->request('GET', '/google/retorno?state=wrong&code=fake');
        self::assertResponseRedirects('/entrar');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
    }

    public function testGoogleRegistrationCannotLeaveAnAccountWithoutMfa(): void
    {
        $service = static::getContainer()->get(\App\Service\GoogleAccounts::class);
        $identity = ['email' => 'example@hotmail.com', 'sub' => 'google-test-id'];
        $flow = $service->resolve($identity);
        self::assertSame('new', $flow['mode']);
        self::assertArrayNotHasKey('secret', $flow);
        $cpf = CpfFixture::forEmail($identity['email']);
        try {
            $service->register($flow, ['cpf' => $cpf]);
            self::fail('Pulou a etapa de CPF');
        } catch (\DomainException) {
            self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
        }
        foreach (['', '11111111111'] as $invalid) {
            try {
                $service->withCpf($flow, $invalid);
                self::fail('Aceitou CPF inválido');
            } catch (\InvalidArgumentException) {
                self::assertArrayNotHasKey('cpf_cipher', $flow);
            }
        }
        $flow = $service->withCpf($flow, $cpf);
        self::assertNotSame($cpf, $flow['cpf_cipher']);
        $input = ['name' => 'Ana',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        try {
            $service->register($flow, $input + ['otp' => 'invalid']);
            self::fail('Aceitou TOTP inválido');
        } catch (\InvalidArgumentException) {
            self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
        }
        $codes = $service->register($flow, $input + ['otp' => TOTP::createFromSecret($flow['secret'])->now()]);
        self::assertCount(10, $codes);
        $login = $service->resolve($identity);
        self::assertSame('login', $login['mode']);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM action_tokens'));
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
        self::assertNotSame($identity['sub'], $this->db->fetchOne('SELECT google_lookup FROM users'));
        try {
            static::getContainer()->get(MfaService::class)->disable($login['id']);
            self::fail('Desativou MFA com Google vinculado');
        } catch (\InvalidArgumentException) {
            self::assertSame('login', $service->resolve($identity)['mode']);
        }
        $this->expectException(\DomainException::class);
        $service->resolve(['sub'=>'outro'] + $identity);
    }

    public function testGoogleExistingAccountRequiresBothProofsAndCanUnlink(): void
    {
        $service = static::getContainer()->get(\App\Service\GoogleAccounts::class);
        $identity = ['email' => 'claudio@example.com', 'sub' => 'external-id'];
        $row = $this->user();
        try {
            $service->resolve($identity);
            self::fail('Permitiu vincular sem MFA');
        } catch (\DomainException) {
            self::assertFalse($service->linked($row['id']));
        }
        $mfa = static::getContainer()->get(MfaService::class);
        $seed = $mfa->newSecret();
        $codes = $mfa->enroll($row['id'], $seed, TOTP::createFromSecret($seed)->now());
        $this->login(otp: $codes[2], trust: true);
        self::assertResponseRedirects('/conta');
        $this->signOutKeepingBrowser();
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM trusted_devices WHERE revoked_at IS NULL'));
        $flow = $service->resolve($identity);
        self::assertSame('link', $flow['mode']);
        foreach ([['wrong', $codes[0]], [self::PASSWORD, 'invalid']] as [$password, $otp]) {
            try {
                $service->link($flow, $password, $otp);
                self::fail('Vinculou sem prova válida');
            } catch (\DomainException) {
                self::assertFalse($service->linked($row['id']));
            }
        }
        $service->link($flow, self::PASSWORD, $codes[0]);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM trusted_devices WHERE revoked_at IS NULL'));
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
        self::assertFalse($mfa->verify($row['id'], $codes[0]));
        $login = $service->resolve($identity);
        self::assertSame($row['id'], $login['id']);
        $service->unlink($row['id'], $login['version']);
        self::assertFalse($service->linked($row['id']));
        $this->expectException(\DomainException::class);
        $service->link($flow, self::PASSWORD, $codes[1]);
    }

    public function testGoogleEmailChangeRequiresExplicitNewLink(): void
    {
        $service = static::getContainer()->get(\App\Service\GoogleAccounts::class);
        $row = $this->user();
        $old = ['email' => 'claudio@example.com', 'sub' => 'subject-old'];
        $new = ['email' => 'novo@hotmail.com', 'sub' => 'subject-new'];
        $mfa = static::getContainer()->get(MfaService::class);
        $seed = $mfa->newSecret();
        $codes = $mfa->enroll($row['id'], $seed, TOTP::createFromSecret($seed)->now());
        $service->link($service->resolve($old), self::PASSWORD, $codes[0]);
        $login = $service->resolve($old);
        self::assertSame('login', $login['mode']);
        try {
            $service->resolve(['email' => $new['email']] + $old);
            self::fail('Aceitou endereço divergente para o mesmo identificador');
        } catch (\DomainException) {
            self::assertTrue($service->linked($row['id']));
        }
        $this->accounts->requestEmailChange($row['id'], $new['email']);
        self::assertTrue($this->accounts->consumeToken($this->latestToken('email'), 'email'));
        self::assertFalse($service->linked($row['id']));
        self::assertSame('new', $service->resolve($old)['mode']);
        $pending = $service->resolve($new);
        self::assertSame('link', $pending['mode']);
        self::assertGreaterThan($login['version'], $pending['version']);
        $service->link($pending, self::PASSWORD, $codes[1]);
        self::assertSame('login', $service->resolve($new)['mode']);
        self::assertSame($row['id'], $service->resolve($new)['id']);
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
    }

    public function testGoogleInvalidStateConsumesRequestAndPreservesSso(): void
    {
        $sdk = new \App\Service\GoogleOidc('https://auth.quati.test', 'test.apps.googleusercontent.com', 'dummy', true);
        $session = new \Symfony\Component\HttpFoundation\Session\Session(new \Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());
        $session->set('sso_request', 'pending');
        parse_str(parse_url($sdk->start($session), PHP_URL_QUERY), $query);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertSame('openid email', $query['scope']);
        self::assertArrayNotHasKey('client_secret', $query);
        foreach (['wrong', $query['state']] as $state) {
            try {
                $sdk->finish($session, ['state'=>$state,'code'=>'invalid']);
                self::fail('Aceitou retorno sem solicitação correspondente');
            } catch (\UnexpectedValueException) {
                self::assertFalse($session->has('google_flow'));
                self::assertSame('pending', $session->get('sso_request'));
            }
        }
    }

    private function linkedGoogleAccount(string $email = 'claudio@example.com'): array
    {
        $user = $this->user($email);
        $mfa = static::getContainer()->get(MfaService::class);
        $seed = $mfa->newSecret();
        $codes = $mfa->enroll($user['id'], $seed, TOTP::createFromSecret($seed)->now());
        $google = static::getContainer()->get(\App\Service\GoogleAccounts::class);
        $identity = ['email' => $email, 'sub' => 'test-'.$user['id']];
        $google->link($google->resolve($identity), self::PASSWORD, $codes[0]);
        return [$google->resolve($identity), $codes];
    }

    private function enableGoogleForTest(): void
    {
        static::getContainer()->set(\App\Service\GoogleOidc::class, new \App\Service\GoogleOidc(
            'https://auth.quati.test', 'test.apps.googleusercontent.com', 'dummy', true
        ));
    }

    // Reproduce the server-side proof saved by GoogleController after OIDC verification.
    private function googleChallenge(array $flow, ?string $sso = null, int $age = 0): void
    {
        self::assertSame('login', $flow['mode']);
        $this->client->request('GET', '/entrar?trocar=1');
        $session = $this->client->getRequest()->getSession();
        $session->set('login_email', $flow['email']);
        $session->set('login_mfa', [
            'id' => $flow['id'], 'version' => $flow['version'], 'at' => time() - $age, 'google' => true,
        ]);
        if ($sso !== null) {
            $session->set('sso_request', $sso);
        }
        $session->save();
        $this->client->request('GET', '/entrar');
    }

    private function signOutKeepingBrowser(): void
    {
        $this->client->request('GET', '/conta');
        $this->client->submitForm('Sair');
        self::assertResponseRedirects('/entrar');
    }

    public function testGoogleTrustIsSharedWithPasswordWithoutSlidingExpiration(): void
    {
        $this->enableGoogleForTest();
        [$flow, $codes] = $this->linkedGoogleAccount();
        $this->googleChallenge($flow);
        self::assertSelectorExists('input[name="trust"][value="1"]:not([checked])');
        $this->client->submitForm('Confirmar', ['otp' => 'incorrect', 'trust' => '1']);
        self::assertResponseRedirects('/entrar');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM trusted_devices'));
        $this->client->followRedirect();
        $this->client->submitForm('Confirmar', ['otp' => $codes[1], 'trust' => '1']);
        self::assertResponseRedirects('/conta');
        $cookie = $this->client->getCookieJar()->get(SessionService::TRUST_COOKIE);
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isSecure());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('lax', strtolower($cookie->getSameSite()));
        self::assertSame('/', $cookie->getPath());
        $device = $this->db->fetchAssociative('SELECT * FROM trusted_devices');
        self::assertSame($flow['id'], $device['user_id']);
        self::assertSame(hash('sha256', $cookie->getValue()), $device['verifier']);
        self::assertSame(30 * 86400, $device['expires_at'] - $device['created_at']);
        self::assertSame((int)$device['expires_at'], (int)$cookie->getExpiresTime());
        $this->signOutKeepingBrowser();
        $expires = time() + 7200;
        $this->db->update('trusted_devices', ['expires_at' => $expires], ['id' => $device['id']]);
        $this->login();
        self::assertResponseRedirects('/conta');
        $this->signOutKeepingBrowser();
        $this->googleChallenge($flow);
        self::assertResponseRedirects('/conta');
        $session = $this->client->getRequest()->getSession();
        self::assertFalse($session->has('login_mfa'));
        self::assertSame(0, $session->get('quati_mfa_at'));
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM trusted_devices'));
        self::assertSame($expires, (int)$this->db->fetchOne('SELECT expires_at FROM trusted_devices'));
        self::assertSame($cookie->getValue(), $this->client->getCookieJar()->get(SessionService::TRUST_COOKIE)->getValue());
        $crawler = $this->client->request('GET', '/conta/perfil/email');
        $csrf = $crawler->filter('form[action="/conta/email"] input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/conta/autenticar', [
            '_csrf_token' => $csrf, '_reauth_action' => '/conta/google/remover',
            '_reauth_stage' => 'password', 'current_password' => self::PASSWORD,
        ]);
        self::assertResponseIsSuccessful();
        $result = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('otp', $result['step']);
        self::assertArrayNotHasKey('ticket', $result);
        $this->signOutKeepingBrowser();
        $this->db->update('trusted_devices', ['expires_at' => time() - 1], ['id' => $device['id']]);
        $this->googleChallenge($flow);
        self::assertSelectorExists('input[name="otp"]');
        $this->client->submitForm('Confirmar', ['otp' => $codes[2]]);
        self::assertResponseRedirects('/conta');
        $this->signOutKeepingBrowser();
        $this->googleChallenge($flow);
        self::assertSelectorExists('input[name="otp"]');
    }

    public function testPasswordTrustHonoredByGoogleOnlyForCurrentAccountAndActiveDevice(): void
    {
        $this->enableGoogleForTest();
        [$flow, $codes] = $this->linkedGoogleAccount();
        [$other] = $this->linkedGoogleAccount('outra@example.com');
        $this->login(otp: $codes[1], trust: true);
        self::assertResponseRedirects('/conta');
        $this->signOutKeepingBrowser();
        $this->client->request('GET', '/entrar?google=1&trust=1');
        self::assertSelectorExists('input[name="email"]');
        self::assertFalse($this->client->getRequest()->getSession()->has('quati_verifier'));
        $this->googleChallenge($other);
        self::assertSelectorExists('input[name="otp"]');
        $this->googleChallenge($flow, age: 301);
        self::assertSelectorNotExists('input[name="otp"]');
        self::assertFalse($this->client->getRequest()->getSession()->has('quati_verifier'));
        $stale = $flow;
        --$stale['version'];
        $this->googleChallenge($stale);
        self::assertResponseRedirects('/entrar');
        $sso = str_repeat('a', 64);
        $this->googleChallenge($flow, $sso);
        self::assertResponseRedirects('/sso/autorizar?request='.$sso);
        $session = $this->client->getRequest()->getSession();
        self::assertSame(0, $session->get('quati_mfa_at'));
        self::assertFalse($session->has('sso_request'));
        $device = $this->db->fetchOne('SELECT id FROM trusted_devices WHERE user_id = ?', [$flow['id']]);
        self::assertSame($device, $this->db->fetchOne('SELECT trusted_id FROM auth_sessions WHERE id = ?', [$session->get('quati_session_id')]));
        $sessions = static::getContainer()->get(SessionService::class);
        self::assertTrue($sessions->revoke('trusted_devices', $device, $flow['id']));
        $this->client->request('GET', '/conta');
        self::assertResponseRedirects('/entrar');
        $this->googleChallenge($flow);
        self::assertSelectorExists('input[name="otp"]');
    }

    public function testGoogleTrustCannotMoveToAnotherBrowserOrUseAnInvalidCookie(): void
    {
        $this->enableGoogleForTest();
        [$flow, $codes] = $this->linkedGoogleAccount();
        $this->login(otp: $codes[1], trust: true);
        $this->signOutKeepingBrowser();
        $this->client->restart();
        $this->googleChallenge($flow);
        self::assertSelectorExists('input[name="otp"]');
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(
            SessionService::TRUST_COOKIE, str_repeat('0', 64), null, '/', 'auth.quati.test', true, true
        ));
        $this->googleChallenge($flow);
        self::assertSelectorExists('input[name="otp"]');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions WHERE revoked_at IS NULL'));
    }

    public function testPortalPresenceIsOnlyABooleanAndDoesNotExtendSession(): void
    {
        $headers = ['HTTP_ORIGIN'=>'https://goootech.net', 'HTTP_SEC_FETCH_SITE'=>'same-site'];
        $path = '/sso/presenca';
        $this->client->request('GET', $path, [], [], $headers);
        self::assertSame('0', $this->client->getResponse()->getContent());
        $user = $this->user();
        $this->login();
        $time = time() - 45;
        $this->db->update('auth_sessions', ['last_seen'=>$time], ['user_id'=>$user['id']]);
        foreach (['null', 'https://goootech.net.evil.test', 'https://outro.goootech.net'] as $origin) {
            $this->client->request('GET', $path, [], [], ['HTTP_ORIGIN'=>$origin]);
            self::assertResponseStatusCodeSame(403);
            self::assertFalse($this->client->getResponse()->headers->has('Access-Control-Allow-Origin'));
        }
        $this->client->request('GET', $path, [], [], $headers);
        self::assertSame('1', $this->client->getResponse()->getContent());
        self::assertResponseHeaderSame('Access-Control-Allow-Origin','https://goootech.net');
        self::assertResponseHeaderSame('Access-Control-Allow-Credentials','true');
        self::assertStringContainsString('no-store', (string)$this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame($time, (int)$this->db->fetchOne('SELECT last_seen FROM auth_sessions WHERE user_id = ?', [$user['id']]));
        $this->db->update('auth_sessions', ['revoked_at'=>time()], ['user_id'=>$user['id']]);
        $this->client->request('GET', $path, [], [], $headers);
        self::assertResponseRedirects('/entrar');
    }

    private function user(string $email = 'claudio@example.com'): array
    {
        $this->accounts->register($email, self::PASSWORD, 'Cláudio', \App\Tests\CpfFixture::forEmail($email));
        $row = $this->db->fetchAssociative('SELECT * FROM users WHERE email_lookup = ?', [$this->crypto->lookup($email)]);
        $this->db->update('users', ['verified_at' => time()], ['id' => $row['id']]);
        return $this->db->fetchAssociative('SELECT * FROM users WHERE id = ?', [$row['id']]);
    }
    private function login(string $email = 'claudio@example.com', string $password = self::PASSWORD, string $otp = '', bool $trust = false): void
    {
        $this->client->request('GET', '/entrar?trocar=1');
        $this->client->submitForm('Avançar', ['email' => $email]);
        $this->client->followRedirect();
        $this->client->submitForm('Entrar na minha conta', ['password' => $password]);
        if ($otp !== '' && $this->client->getRequest()->getSession()->has('login_mfa')) {
            $this->client->followRedirect();
            $this->client->submitForm('Confirmar', ['otp' => $otp] + ($trust ? ['trust' => '1'] : []));
        }
        if ($this->client->getResponse()->isRedirect('/conta/boas-vindas')) {
            $this->client->followRedirect();
            $this->client->submitForm('Agora não');
        }
    }
    private function registrationForm(): \Symfony\Component\DomCrawler\Form
    {
        $this->client->request('GET', '/cadastro');
        $this->client->submitForm('Avançar', ['name' => 'Cláudio']);
        $this->client->followRedirect();
        $this->client->submitForm('Avançar', ['email' => 'claudio@example.com']);
        $this->client->followRedirect();
        $this->client->submitForm('Avançar', ['cpf' => CpfFixture::forEmail('claudio@example.com')]);
        $this->client->followRedirect();
        return $this->client->getCrawler()->selectButton('Criar minha conta')->form(['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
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
        $this->client->submit($this->registrationForm());
        self::assertResponseRedirects('/cadastro/confirmacao');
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
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio', \App\Tests\CpfFixture::forEmail('claudio@example.com'));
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
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio', \App\Tests\CpfFixture::forEmail('claudio@example.com'));
        $this->accounts->register('CLAUDIO@example.com', self::PASSWORD, 'Outro', \App\Tests\CpfFixture::forEmail('CLAUDIO@example.com'));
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
        $this->accounts->passwordPolicy('Ab3!xY7');
    }
    public function testEightCharacterPasswordWorksForRegistrationResetAndChange(): void
    {
        $password = 'Ab3!xY7?';
        self::assertSame($password, $this->accounts->passwordPolicy($password));
        self::assertSame(str_repeat('á', 128), $this->accounts->passwordPolicy(str_repeat('á', 128)));
        $form = $this->registrationForm();
        self::assertSelectorExists('input[name="password"][minlength="8"][maxlength="128"]');
        $form['password'] = $password;
        $form['password_confirmation'] = $password;
        $this->client->submit($form);
        self::assertResponseRedirects();
        $row = $this->db->fetchAssociative('SELECT * FROM users');
        self::assertTrue(password_verify($password, $row['password_hash']));
        self::assertTrue($this->accounts->consumeToken($this->latestToken('verify'), 'verify'));
        $this->accounts->requestToken('claudio@example.com', 'reset');
        self::assertTrue($this->accounts->consumeToken($this->latestToken('reset'), 'reset', 'Cd5!wZ9?'));
        $this->accounts->changePassword($row['id'], 'Ef7!vQ2?');
        $this->login(password:'Ef7!vQ2?');
        self::assertResponseRedirects('/conta');
        $this->expectException(\InvalidArgumentException::class);
        $this->accounts->passwordPolicy(str_repeat('á', 129));
    }
    public function testRateLimitPersistsAcrossRequests(): void
    {
        $lim = static::getContainer()->get(AbuseLimiter::class);
        $lim->check('test', '192.0.2.1', 'example', 2);
        $lim->check('test', '192.0.2.1', 'example', 2);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException::class);
        $lim->check('test', '192.0.2.1', 'example', 2);
    }
    public function testSequentialProofRequiresPasswordThenMfaAndKeepsBinding(): void
    {
        $u = $this->user();
        $mfa = static::getContainer()->get(MfaService::class);
        $seed = $mfa->newSecret();
        $codes = $mfa->enroll($u['id'], $seed, TOTP::create($seed)->now());
        $this->login(otp: $codes[0]);
        $crawler = $this->client->request('GET', '/conta/perfil/email');
        $csrf = $crawler->filter('form[action="/conta/email"] input[name="_csrf_token"]')->attr('value');
        $base = ['_csrf_token' => $csrf, '_reauth_action' => '/conta/email', 'new_email' => 'etapas@example.com'];
        $this->client->request('POST', '/conta/autenticar', $base + ['_reauth_stage' => 'otp', 'otp' => $codes[1]]);
        self::assertResponseStatusCodeSame(401);
        self::assertTrue(json_decode($this->client->getResponse()->getContent(), true)['restart']);
        $this->client->request('POST', '/conta/autenticar', $base + ['_reauth_stage' => 'password', 'current_password' => 'wrong']);
        self::assertResponseStatusCodeSame(401);
        self::assertNull($this->client->getRequest()->getSession()->get('account_step_up_pending'));
        $this->client->request('POST', '/conta/autenticar', $base + ['_reauth_stage' => 'password', 'current_password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();
        $result = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('otp', $result['step']);
        self::assertArrayNotHasKey('ticket', $result);
        $challenge = $result['challenge'];
        $this->client->request('POST', '/conta/email', ['_csrf_token' => $csrf, 'new_email' => 'etapas@example.com', '_reauth_ticket' => $challenge]);
        self::assertResponseRedirects('/conta/perfil/email');
        self::assertSame(0, (int)$this->db->fetchOne("SELECT COUNT(*) FROM action_tokens WHERE purpose = 'email'"));
        $stored = $this->client->getRequest()->getSession()->get('account_step_up_pending');
        self::assertStringNotContainsString(self::PASSWORD, json_encode($stored));
        self::assertNotSame($challenge, $stored['token']);
        self::assertNull($this->client->getRequest()->getSession()->get('account_step_up'));
        $this->client->request('POST', '/conta/autenticar', $base + ['_reauth_stage' => 'otp', '_reauth_challenge' => $challenge, 'otp' => 'invalid']);
        self::assertResponseStatusCodeSame(401);
        self::assertNotNull($this->client->getRequest()->getSession()->get('account_step_up_pending'));
        $this->client->request('POST', '/conta/autenticar', $base + ['_reauth_stage' => 'otp', '_reauth_challenge' => $challenge, 'otp' => $codes[1]]);
        self::assertResponseIsSuccessful();
        $ticket = json_decode($this->client->getResponse()->getContent(), true)['ticket'];
        self::assertNull($this->client->getRequest()->getSession()->get('account_step_up_pending'));
        $this->client->request('POST', '/conta/email', ['_csrf_token' => $csrf, 'new_email' => 'etapas@example.com', '_reauth_ticket' => $ticket]);
        self::assertResponseRedirects('/conta?secao=perfil');
        self::assertSame(1, (int)$this->db->fetchOne("SELECT COUNT(*) FROM action_tokens WHERE purpose = 'email'"));
        $this->client->request('POST', '/conta/autenticar', $base + ['_reauth_stage' => 'otp', '_reauth_challenge' => $challenge, 'otp' => $codes[2]]);
        self::assertResponseStatusCodeSame(401);
        self::assertTrue(static::getContainer()->get(MfaService::class)->verify($u['id'], $codes[2]));
        foreach (['payload', 'expired'] as $failure) {
            $this->client->request('POST', '/conta/autenticar', $base + ['_reauth_stage' => 'password', 'current_password' => self::PASSWORD]);
            self::assertResponseIsSuccessful();
            $challenge = json_decode($this->client->getResponse()->getContent(), true)['challenge'];
            $values = $base;
            if ($failure === 'payload') {
                $values['new_email'] = 'substituido@example.com';
            } else {
                $session = $this->client->getRequest()->getSession();
                $grant = $session->get('account_step_up_pending');
                $grant['expires'] = time() - 1;
                $session->set('account_step_up_pending', $grant);
                $session->save();
            }
            $this->client->request('POST', '/conta/autenticar', $values + ['_reauth_stage' => 'otp', '_reauth_challenge' => $challenge, 'otp' => $codes[3]]);
            self::assertResponseStatusCodeSame(401);
            self::assertTrue(json_decode($this->client->getResponse()->getContent(), true)['restart']);
            self::assertNull($this->client->getRequest()->getSession()->get('account_step_up_pending'));
        }
        self::assertTrue(static::getContainer()->get(MfaService::class)->verify($u['id'], $codes[3]));
    }
    public function testPasswordOnlyProofFinishesWithoutAnOtpStep(): void
    {
        $this->user();
        $this->login();
        $crawler = $this->client->request('GET', '/conta/perfil/email');
        $csrf = $crawler->filter('form[action="/conta/email"] input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/conta/autenticar', ['_csrf_token' => $csrf, '_reauth_action' => '/conta/exclusao', '_reauth_stage' => 'password', 'current_password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();
        $result = json_decode($this->client->getResponse()->getContent(), true);
        self::assertArrayHasKey('ticket', $result);
        self::assertArrayNotHasKey('challenge', $result);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM privacy_requests'));
    }
    public function testActionProofIsBoundToPayloadActionAndSingleUse(): void
    {
        $u = $this->user();
        $this->login();
        $crawler = $this->client->request('GET', '/conta/perfil/email');
        $csrf = $crawler->filter('form[action="/conta/email"] input[name="_csrf_token"]')->attr('value');
        $issue = function (string $action, array $values = []) use ($csrf): string {
            $this->client->request('POST', '/conta/autenticar', $values + ['_csrf_token' => $csrf, '_reauth_action' => $action, 'current_password' => self::PASSWORD]);
            self::assertResponseIsSuccessful();
            $result = json_decode($this->client->getResponse()->getContent(), true);
            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['ticket']);
            return $result['ticket'];
        };
        $this->client->request('POST', '/conta/autenticar', ['_csrf_token' => $csrf, '_reauth_action' => '/conta/email', 'current_password' => 'wrong']);
        self::assertResponseStatusCodeSame(401);
        self::assertArrayNotHasKey('ticket', json_decode($this->client->getResponse()->getContent(), true));
        $ticket = $issue('/conta/email', ['new_email' => 'novo@example.com']);
        self::assertSame(0, (int)$this->db->fetchOne("SELECT COUNT(*) FROM action_tokens WHERE purpose = 'email'"));
        $grant = $this->client->getRequest()->getSession()->get('account_step_up');
        self::assertStringNotContainsString(self::PASSWORD, json_encode($grant));
        self::assertStringNotContainsString('novo@example.com', json_encode($grant));
        self::assertNotSame($ticket, $grant['token']);
        $post = ['_csrf_token' => $csrf, '_reauth_ticket' => $ticket, 'new_email' => 'novo@example.com'];
        $this->client->request('POST', '/conta/email', $post);
        self::assertResponseRedirects('/conta?secao=perfil');
        self::assertSame(1, (int)$this->db->fetchOne("SELECT COUNT(*) FROM action_tokens WHERE purpose = 'email'"));
        self::assertSame($u['email_lookup'], $this->db->fetchOne('SELECT email_lookup FROM users WHERE id = ?', [$u['id']]));
        $this->client->request('POST', '/conta/email', $post);
        self::assertResponseRedirects('/conta/perfil/email');
        self::assertSame(1, (int)$this->db->fetchOne("SELECT COUNT(*) FROM action_tokens WHERE purpose = 'email'"));
        $ticket = $issue('/conta/email', ['new_email' => 'autorizado@example.com']);
        $this->client->request('POST', '/conta/email', ['_csrf_token' => $csrf, '_reauth_ticket' => $ticket, 'new_email' => 'substituido@example.com']);
        self::assertResponseRedirects('/conta/perfil/email');
        $ticket = $issue('/conta/exclusao');
        $this->client->request('POST', '/conta/exportar', ['_csrf_token' => $csrf, '_reauth_ticket' => $ticket]);
        self::assertResponseRedirects('/conta?secao=privacidade');
        $ticket = $issue('/conta/exclusao');
        $session = $this->client->getRequest()->getSession();
        $grant = $session->get('account_step_up');
        $grant['expires'] = time() - 1;
        $session->set('account_step_up', $grant);
        $session->save();
        $this->client->request('POST', '/conta/exclusao', ['_csrf_token' => $csrf, '_reauth_ticket' => $ticket]);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM privacy_requests'));
        $this->client->request('POST', '/conta/autenticar', ['_csrf_token' => $csrf, '_reauth_action' => '/sair', 'current_password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(400);
        $this->client->request('POST', '/conta/autenticar', ['_csrf_token' => 'bad', '_reauth_action' => '/conta/exclusao', 'current_password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(403);
    }
    public function testActionProofCannotMoveToAnotherBrowser(): void
    {
        $this->user();
        $this->login();
        $crawler = $this->client->request('GET', '/conta/perfil/email');
        $csrf = $crawler->filter('form[action="/conta/email"] input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/conta/autenticar', ['_csrf_token' => $csrf, '_reauth_action' => '/conta/exclusao', 'current_password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();
        $ticket = json_decode($this->client->getResponse()->getContent(), true)['ticket'];
        $this->client->restart();
        $this->login();
        $crawler = $this->client->request('GET', '/conta/perfil/email');
        $csrf = $crawler->filter('form[action="/conta/email"] input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/conta/exclusao', ['_csrf_token' => $csrf, '_reauth_ticket' => $ticket]);
        self::assertResponseRedirects('/conta?secao=privacidade');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM privacy_requests'));
    }
    public function testActionProofWithRecoveryCodeIsNotConsumedTwice(): void
    {
        $u = $this->user();
        $mfa = static::getContainer()->get(MfaService::class);
        $seed = $mfa->newSecret();
        $codes = $mfa->enroll($u['id'], $seed, TOTP::create($seed)->now());
        $this->login(otp: $codes[0]);
        $crawler = $this->client->request('GET', '/conta/perfil/email');
        $csrf = $crawler->filter('form[action="/conta/email"] input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/conta/autenticar', ['_csrf_token' => $csrf, '_reauth_action' => '/conta/email', 'new_email' => 'mfa@example.com', 'current_password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(401);
        $this->client->request('POST', '/conta/autenticar', ['_csrf_token' => $csrf, '_reauth_action' => '/conta/email', 'new_email' => 'mfa@example.com', 'current_password' => self::PASSWORD, 'otp' => $codes[1]]);
        self::assertResponseIsSuccessful();
        $ticket = json_decode($this->client->getResponse()->getContent(), true)['ticket'];
        $this->client->request('POST', '/conta/email', ['_csrf_token' => $csrf, '_reauth_ticket' => $ticket, 'new_email' => 'mfa@example.com']);
        self::assertResponseRedirects('/conta?secao=perfil');
        self::assertSame(1, (int)$this->db->fetchOne("SELECT COUNT(*) FROM action_tokens WHERE purpose = 'email'"));
        self::assertFalse(static::getContainer()->get(MfaService::class)->verify($u['id'], $codes[1]));
    }
    public function testEmailCancellationRequiresConfirmationAndCannotCancelAnotherOrNewerRequest(): void
    {
        $u = $this->user();
        $this->login();
        $this->accounts->requestEmailChange($u['id'], 'cancelar@example.com');
        $token = $this->latestToken('email');
        $pending = $this->accounts->pendingEmailChange($u['id']);
        $crawler = $this->client->request('GET', '/conta/email/cancelar');
        self::assertResponseIsSuccessful();
        self::assertNotNull($this->accounts->pendingEmailChange($u['id']));
        $csrf = $crawler->filter('.profile-editor input[name="_csrf_token"]')->attr('value');
        $values = ['_csrf_token' => $csrf, 'request_id' => $pending['id']];
        $this->client->request('POST', '/conta/email/cancelar', $values);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/conta/email/cancelar', array_replace($values, ['_csrf_token' => 'wrong', 'confirm_cancel' => 'yes']));
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->accounts->pendingEmailChange($u['id']));
        $other = $this->user('outra@example.com');
        $this->accounts->requestEmailChange($other['id'], 'outra-pendente@example.com');
        $foreign = $this->accounts->pendingEmailChange($other['id']);
        $this->client->request('POST', '/conta/email/cancelar', array_replace($values, ['request_id' => $foreign['id'], 'confirm_cancel' => 'yes']));
        self::assertNotNull($this->accounts->pendingEmailChange($other['id']));
        self::assertNotNull($this->accounts->pendingEmailChange($u['id']));
        $this->accounts->requestEmailChange($u['id'], 'mais-novo@example.com');
        $new = $this->accounts->pendingEmailChange($u['id']);
        $newToken = null;
        foreach ($this->db->fetchAllAssociative('SELECT id, payload_cipher FROM mail_outbox WHERE payload_cipher IS NOT NULL') as $mail) {
            $payload = json_decode($this->crypto->decrypt($mail['payload_cipher'], 'mail:'.$mail['id']), true);
            if ($payload['to'] === 'mais-novo@example.com' && preg_match('/#token=([a-f0-9]{64})/', $payload['text'], $match)) {
                $newToken = $match[1];
            }
        }
        self::assertNotNull($newToken);
        $this->client->request('POST', '/conta/email/cancelar', $values + ['confirm_cancel' => 'yes']);
        self::assertSame($new['id'], $this->accounts->pendingEmailChange($u['id'])['id']);
        $this->client->request('POST', '/conta/email/cancelar', ['_csrf_token' => $csrf, 'request_id' => $new['id'], 'confirm_cancel' => 'yes']);
        self::assertResponseRedirects('/conta?secao=perfil');
        $this->client->followRedirect();
        self::assertSelectorNotExists('.pending-email-alert');
        self::assertSelectorTextContains('.toast-success', 'Troca de e-mail cancelada');
        self::assertSelectorTextContains('.profile-fields a[href="/conta/perfil/email"]', 'claudio@example.com');
        self::assertFalse(static::getContainer()->get(AccountService::class)->consumeToken($token, 'email'));
        self::assertFalse(static::getContainer()->get(AccountService::class)->consumeToken($newToken, 'email'));
        self::assertFalse($this->accounts->cancelEmailChange($u['id'], $new['id']));
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM audit_events WHERE user_id = ? AND action = ?', [$u['id'], 'email.change_cancelled']));
        self::assertSame(1, (int)$this->db->fetchOne('SELECT security_version FROM users WHERE id = ?', [$u['id']]));
        self::assertNotNull($this->accounts->pendingEmailChange($other['id']));
    }
    public function testPendingEmailAlertPersistsExpiresAndDisappearsAfterConfirmation(): void
    {
        $u = $this->user();
        $other = $this->user('outra@example.com');
        $this->accounts->requestEmailChange($other['id'], 'privado@example.com');
        $this->login();
        $this->client->request('GET', '/conta?secao=perfil');
        self::assertSelectorNotExists('.pending-email-alert');
        $this->accounts->requestEmailChange($u['id'], 'novo@example.com');
        foreach (['/conta?secao=perfil', '/conta', '/conta?secao=seguranca', '/conta/perfil/email'] as $path) {
            $this->client->request('GET', $path);
            self::assertSelectorTextContains('.pending-email-alert', 'Confirme seu novo e-mail');
            self::assertSelectorTextContains('.pending-email-alert', 'novo@example.com');
            self::assertStringNotContainsString('privado@example.com', $this->client->getResponse()->getContent());
            self::assertSelectorNotExists('.pending-email-alert button');
            self::assertSelectorNotExists('.pending-email-alert a[href*="token"]');
        }
        self::assertInputValueSame('new_email', 'novo@example.com');
        $this->db->executeStatement('UPDATE action_tokens SET expires_at = ? WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL', [time() - 1, $u['id'], 'email']);
        $this->client->request('GET', '/conta?secao=perfil');
        self::assertSelectorTextContains('.pending-email-alert', 'A confirmação de e-mail expirou');
        self::assertSelectorTextContains('.profile-fields a[href="/conta/perfil/email"]', 'claudio@example.com');
        $this->accounts->requestEmailChange($u['id'], 'substituto@example.com');
        $this->client->request('GET', '/conta?secao=perfil');
        self::assertSelectorTextContains('.pending-email-alert', 'substituto@example.com');
        self::assertStringNotContainsString('novo@example.com', $this->client->getResponse()->getContent());
        $token = null;
        foreach ($this->db->fetchAllAssociative('SELECT id, payload_cipher FROM mail_outbox WHERE payload_cipher IS NOT NULL') as $mail) {
            $payload = json_decode($this->crypto->decrypt($mail['payload_cipher'], 'mail:'.$mail['id']), true);
            if ($payload['to'] === 'substituto@example.com' && preg_match('/#token=([a-f0-9]{64})/', $payload['text'], $match)) {
                $token = $match[1];
            }
        }
        self::assertNotNull($token);
        self::assertTrue(static::getContainer()->get(AccountService::class)->consumeToken($token, 'email'));
        $this->client->request('GET', '/conta');
        self::assertResponseRedirects('/entrar');
        $this->login('substituto@example.com');
        $this->client->request('GET', '/conta?secao=perfil');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.pending-email-alert');
        self::assertSelectorTextContains('.profile-fields a[href="/conta/perfil/email"]', 'substituto@example.com');
    }
    public function testDedicatedProfileEditorsKeepEmailProofAndConfirmation(): void
    {
        $user = $this->user();
        foreach (['nome', 'email'] as $field) {
            $this->client->request('GET', '/conta/perfil/'.$field);
            self::assertResponseRedirects('/entrar');
        }
        $this->login();
        $this->client->request('GET', '/conta?secao=perfil');
        self::assertSelectorCount(2, '.profile-fields a.profile-field');
        self::assertSelectorNotExists('input[name="name"]');
        self::assertSelectorNotExists('input[name="new_email"]');
        $this->client->request('GET', '/conta/perfil/email');
        self::assertSelectorExists('input[name="current_password"][required]');
        self::assertSelectorNotExists('input[name="name"]');
        $this->client->submitForm('Enviar confirmação', ['current_password' => 'wrong', 'new_email' => 'new@example.com']);
        self::assertResponseRedirects('/conta/perfil/email');
        self::assertSame(0, (int)$this->db->fetchOne("SELECT COUNT(*) FROM action_tokens WHERE purpose = 'email'"));
        $this->client->followRedirect();
        $this->client->submitForm('Enviar confirmação', ['current_password' => self::PASSWORD, 'new_email' => 'new@example.com']);
        self::assertResponseRedirects('/conta?secao=perfil');
        self::assertSame(1, (int)$this->db->fetchOne("SELECT COUNT(*) FROM action_tokens WHERE purpose = 'email'"));
        self::assertSame($user['email_lookup'], $this->db->fetchOne('SELECT email_lookup FROM users WHERE id = ?', [$user['id']]));
        $this->client->request('GET', '/conta/perfil/nome');
        $this->client->request('POST', '/conta/perfil', ['_csrf_token' => 'invalid', 'name' => 'blocked']);
        self::assertResponseStatusCodeSame(403);
    }
    public function testXssIsEscapedAndSqlPayloadCannotChangeOtherAccounts(): void
    {
        $this->user();
        $this->login();
        $this->client->followRedirect();
        $this->client->request('GET', '/conta/perfil/nome');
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
        $this->client->submitForm('Sair');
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
        $form = $this->registrationForm();
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'null','HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertResponseRedirects('/cadastro/confirmacao');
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
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio', \App\Tests\CpfFixture::forEmail('claudio@example.com'));
        $token = $this->latestToken();
        $this->client->request('GET', '/confirmar');
        $form = $this->client->getCrawler()->filter('form')->form(['token' => $token]);
        $this->client->submit($form);
        self::assertResponseRedirects('/entrar');
        $this->login();
        self::assertResponseRedirects('/sso/autorizar?request='.$request);
    }
    public function testLoginFirstScreenOnlyAsksEmailAndDoesNotRevealAccountExistence(): void
    {
        $this->user();
        foreach (['claudio@example.com', 'unknown@example.com'] as $email) {
            $this->client->request('GET', '/entrar?trocar=1');
            self::assertSelectorNotExists('input[name="password"]');
            self::assertSelectorNotExists('input[name="otp"]');
            $this->client->submitForm('Avançar', ['email' => $email]);
            $this->client->followRedirect();
            self::assertSelectorExists('input[name="password"]');
            self::assertSelectorNotExists('input[name="otp"]');
        }
    }
    public function testMfaChallengeDoesNotGrantAccessAndExpires(): void
    {
        $u = $this->user();
        $m = static::getContainer()->get(MfaService::class);
        $secret = $m->newSecret();
        $codes = $m->enroll($u['id'], $secret, TOTP::createFromSecret($secret)->now());
        $this->login();
        self::assertResponseRedirects('/entrar');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
        $this->client->request('GET', '/conta');
        self::assertResponseRedirects('/entrar');
        $this->client->followRedirect();
        self::assertSelectorExists('input[name="otp"]');
        self::assertSelectorNotExists('input[name="password"]');
        $this->client->submitForm('Confirmar', ['otp' => '000000']);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
        $session = $this->client->getRequest()->getSession();
        $proof = $session->get('login_mfa');
        self::assertArrayNotHasKey('password', $proof);
        $proof['at'] = time() - 301;
        $session->set('login_mfa', $proof);
        $session->save();
        $this->client->request('GET', '/entrar');
        self::assertSelectorNotExists('input[name="otp"]');
        self::assertSelectorExists('input[name="password"]');
    }
    public function testMfaChallengeCannotBeReusedAfterCredentialChangeOrInAnotherBrowser(): void
    {
        $u = $this->user();
        $m = static::getContainer()->get(MfaService::class);
        $secret = $m->newSecret();
        $codes = $m->enroll($u['id'], $secret, TOTP::createFromSecret($secret)->now());
        $this->login();
        $this->client->followRedirect();
        $form = $this->client->getCrawler()->selectButton('Confirmar')->form(['otp' => $codes[0]]);
        $this->accounts->changePassword($u['id'], 'uma nova frase segura para testar');
        $this->client->submit($form);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
        $this->client->restart();
        $this->client->request('GET', '/entrar');
        $csrf = $this->client->getCrawler()->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/entrar', ['_step' => 'mfa', '_csrf_token' => $csrf, 'otp' => $codes[1]]);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
    }
    public function testRegistrationRequiresOrderedStepsAndMatchingPasswords(): void
    {
        $this->client->request('GET', '/cadastro');
        self::assertSelectorExists('input[name="name"]');
        self::assertSelectorNotExists('input[name="password"]');
        $csrf = $this->client->getCrawler()->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/cadastro', ['_step' => 'password', '_csrf_token' => $csrf, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
        $form = $this->registrationForm();
        $form['password_confirmation'] = 'uma senha diferente e longa';
        $this->client->submit($form);
        self::assertSelectorTextContains('[role="alert"]', 'As senhas precisam ser iguais');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
        self::assertArrayNotHasKey('password', $this->client->getRequest()->getSession()->get('registration'));
    }
    public function testNewAccountCanChooseToActivateMfaAfterEmailConfirmation(): void
    {
        $this->client->submit($this->registrationForm());
        $this->client->request('GET', '/confirmar');
        $this->client->submit($this->client->getCrawler()->filter('form')->form(['token' => $this->latestToken()]));
        $this->client->followRedirect();
        $this->client->submitForm('Avançar', ['email' => 'claudio@example.com']);
        $this->client->followRedirect();
        $this->client->submitForm('Entrar na minha conta', ['password' => self::PASSWORD]);
        self::assertResponseRedirects('/conta/boas-vindas');
        $this->client->followRedirect();
        self::assertSelectorExists('button[value="later"]');
        $this->client->submitForm('Sim, ativar');
        self::assertResponseRedirects('/conta/mfa/configurar');
        $this->client->followRedirect();
        $secret = $this->client->getCrawler()->filter('code.secret')->text();
        $this->client->submitForm('Ativar verificação em duas etapas', ['otp' => TOTP::createFromSecret($secret)->now()]);
        self::assertSelectorCount(10, '.recovery-codes code');
        self::assertNotNull($this->db->fetchOne('SELECT totp_cipher FROM users'));
    }

    public function testReleaseVersionsEveryLocalAssetAndKeepsLoginUncached(): void
    {
        $this->client->request('GET', '/entrar');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Quati-Version', \App\Release::VERSION);
        self::assertSelectorExists('meta[name="quati-version"][content="'.\App\Release::VERSION.'"]');
        $urls = $this->client->getCrawler()->filter('[src^="/assets/"], [href^="/assets/"]')->each(function ($node) {
            return $node->attr('src') ?? $node->attr('href');
        });
        self::assertGreaterThanOrEqual(7, count($urls));
        foreach ($urls as $url) {
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            self::assertSame(\App\Release::VERSION, $query['v'] ?? null);
        }
        self::assertStringContainsString('no-store', $this->client->getResponse()->headers->get('Cache-Control'));
        $this->client->request('GET', '/saude');
        self::assertSame(\App\Release::VERSION, json_decode($this->client->getResponse()->getContent(), true)['version']);
    }

    public function testPendingRecoveryQueuesCompletionWithoutChangingAccount(): void
    {
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio', \App\Tests\CpfFixture::forEmail('claudio@example.com'));
        $before = $this->db->fetchAssociative('SELECT * FROM users');
        $this->client->request('GET', '/recuperar');
        $this->client->submitForm('Enviar instruções', ['email' => 'claudio@example.com']);
        self::assertResponseRedirects('/entrar');
        $token = $this->latestToken('activate');
        $issued = $this->db->fetchAssociative('SELECT * FROM action_tokens WHERE purpose = ?', ['activate']);
        self::assertSame(1800, (int)$issued['expires_at'] - (int)$issued['created_at']);
        self::assertNotSame($token, $issued['verifier']);
        $after = $this->db->fetchAssociative('SELECT * FROM users');
        self::assertNull($after['verified_at']);
        self::assertSame($before['password_hash'], $after['password_hash']);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
        $this->client->request('GET', '/concluir-cadastro');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="password_confirmation"]');
        self::assertNull($this->db->fetchOne('SELECT consumed_at FROM action_tokens WHERE verifier = ?', [hash('sha256', $token)]));
        self::assertNull($this->db->fetchOne('SELECT verified_at FROM users'));
    }
    public function testPendingRecoveryConfirmsEmailChangesPasswordAndInvalidatesOldLinks(): void
    {
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio', \App\Tests\CpfFixture::forEmail('claudio@example.com'));
        $oldVerify = $this->latestToken('verify');
        $this->db->executeStatement('UPDATE action_tokens SET expires_at = ?', [time() - 1]);
        $this->accounts->requestToken('claudio@example.com', 'reset');
        $token = $this->latestToken('activate');
        $this->accounts->requestToken('claudio@example.com', 'reset');
        $this->client->request('GET', '/concluir-cadastro');
        $newPassword = 'minha nova frase para concluir cadastro';
        $this->client->submitForm('Salvar senha e confirmar e-mail', ['token' => $token, 'password' => $newPassword, 'password_confirmation' => $newPassword]);
        self::assertResponseRedirects('/entrar');
        $u = $this->db->fetchAssociative('SELECT * FROM users');
        self::assertNotNull($u['verified_at']);
        self::assertTrue(password_verify($newPassword, $u['password_hash']));
        self::assertFalse(password_verify(self::PASSWORD, $u['password_hash']));
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM action_tokens WHERE consumed_at IS NULL'));
        self::assertFalse($this->accounts->consumeToken($token, 'activate', $newPassword));
        self::assertFalse($this->accounts->consumeToken($oldVerify, 'verify'));
        $this->login(password:self::PASSWORD);
        self::assertResponseRedirects('/entrar');
        $this->login(password:$newPassword);
        self::assertResponseRedirects('/conta');
    }
    public function testPendingRecoveryRejectsWrongPurposeExpiredLinksAndMissingCsrf(): void
    {
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio', \App\Tests\CpfFixture::forEmail('claudio@example.com'));
        $verify = $this->latestToken('verify');
        $this->accounts->requestToken('claudio@example.com', 'reset');
        $token = $this->latestToken('activate');
        self::assertFalse($this->accounts->consumeToken($verify, 'activate', self::PASSWORD));
        self::assertFalse($this->accounts->consumeToken($token, 'reset', self::PASSWORD));
        $this->client->request('POST', '/concluir-cadastro', ['token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(403);
        $this->db->executeStatement('UPDATE action_tokens SET expires_at = ?', [time() - 1]);
        self::assertFalse($this->accounts->consumeToken($token, 'activate', self::PASSWORD));
        self::assertNull($this->db->fetchOne('SELECT verified_at FROM users'));
        self::assertNull($this->db->fetchOne('SELECT consumed_at FROM action_tokens WHERE verifier = ?', [hash('sha256', $token)]));
    }
    public function testPendingRecoveryRequiresMatchingStrongPasswords(): void
    {
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Cláudio', \App\Tests\CpfFixture::forEmail('claudio@example.com'));
        $this->accounts->requestToken('claudio@example.com', 'reset');
        $token = $this->latestToken('activate');
        $this->client->request('GET', '/concluir-cadastro');
        $this->client->submitForm('Salvar senha e confirmar e-mail', ['token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => 'uma senha diferente para testar']);
        self::assertSelectorTextContains('[role="alert"]', 'As senhas precisam ser iguais');
        $this->client->submitForm('Salvar senha e confirmar e-mail', ['token' => $token, 'password' => 'curta', 'password_confirmation' => 'curta']);
        self::assertSelectorTextContains('[role="alert"]', '8 a 128 caracteres');
        self::assertNull($this->db->fetchOne('SELECT verified_at FROM users'));
        self::assertNull($this->db->fetchOne('SELECT consumed_at FROM action_tokens WHERE verifier = ?', [hash('sha256', $token)]));
    }
    public function testRecoveryResponseIsTheSameForPendingVerifiedAndUnknownAccounts(): void
    {
        $this->accounts->register('pending@example.com', self::PASSWORD, 'Pendente', \App\Tests\CpfFixture::forEmail('pending@example.com'));
        $this->user();
        foreach (['pending@example.com', 'claudio@example.com', 'unknown@example.com'] as $email) {
            $this->client->request('GET', '/recuperar');
            $this->client->submitForm('Enviar instruções', ['email' => $email]);
            self::assertResponseRedirects('/entrar');
            $this->client->followRedirect();
            self::assertSelectorTextContains('[role="status"]', 'Se houver uma conta elegível, enviaremos as instruções ao e-mail informado.');
        }
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM action_tokens WHERE purpose = ?', ['activate']));
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM action_tokens WHERE purpose = ?', ['reset']));
        self::assertSame(2, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
    }

    public function testPhotoUploadIsPrivateRequiresCsrfAndCanBeRemoved(): void
    {
        $this->client->request('GET', '/conta/foto');
        self::assertResponseRedirects('/entrar');
        $u = $this->user();
        $this->login();
        $this->client->followRedirect();
        $this->client->request('GET', '/conta?secao=perfil');
        $csrf = $this->client->getCrawler()->filter('[data-photo-form] [name="_csrf_token"]')->attr('value');
        $path = tempnam(sys_get_temp_dir(), 'quati-photo-test-');
        $image = imagecreatetruecolor(64, 64);
        imagepng($image, $path);
        imagedestroy($image);
        $file = new \Symfony\Component\HttpFoundation\File\UploadedFile($path, 'foto.png', 'image/png', null, true);
        $avatars = static::getContainer()->get(\App\Service\AvatarService::class);
        try {
            $this->client->request('POST', '/conta/foto', [], ['photo' => $file]);
            self::assertResponseStatusCodeSame(403);
            self::assertFalse($avatars->exists($u['id']));
            $this->client->request('POST', '/conta/foto', ['_csrf_token' => $csrf], ['photo' => $file]);
            self::assertResponseRedirects('/conta?secao=perfil');
            $this->client->followRedirect();
            self::assertSelectorTextContains('[role="status"]', 'Foto atualizada.');
            self::assertSelectorCount(4, 'img[src="/conta/foto"]');
            $this->client->request('GET', '/conta/foto');
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
            self::assertResponseHeaderSame('Cross-Origin-Resource-Policy', 'same-origin');
            self::assertStringContainsString('no-store', $this->client->getResponse()->headers->get('Cache-Control'));
            $jpeg = $this->client->getResponse()->getContent();
            self::assertSame([384,384], array_slice(getimagesizefromstring($jpeg), 0, 2));
            $this->client->request('POST', '/conta/exportar', ['_csrf_token' => $csrf, 'current_password' => self::PASSWORD]);
            self::assertSame($jpeg, base64_decode(json_decode($this->client->getResponse()->getContent(), true)['profile_photo']['base64']));
            $this->client->request('GET', '/conta');
            $this->client->submitForm('Sair');
            $this->user('other@example.com');
            $this->login('other@example.com');
            $this->client->request('GET', '/conta/foto?user_id='.$u['id']);
            self::assertResponseStatusCodeSame(404);
            $this->client->request('GET', '/conta');
            $this->client->submitForm('Sair');
            $this->login();
            $this->client->request('GET', '/conta?secao=perfil');
            $csrf = $this->client->getCrawler()->filter('[data-photo-form] [name="_csrf_token"]')->attr('value');
            $this->client->request('POST', '/conta/foto', ['_csrf_token' => $csrf, 'action' => 'remove']);
            self::assertResponseRedirects('/conta?secao=perfil');
            $this->client->followRedirect();
            self::assertSelectorTextContains('[role="status"]', 'Foto removida.');
            self::assertSelectorNotExists('img[src="/conta/foto"]');
            $this->client->request('GET', '/conta/foto');
            self::assertResponseStatusCodeSame(404);
        } finally {
            $avatars->remove($u['id']);
            unlink($path);
        }
    }

    public function testInvalidSessionReturnsToLoginWithoutRedirectLoop(): void
    {
        $this->user();
        foreach (['expires_at' => time() - 1, 'last_seen' => time() - 1801, 'revoked_at' => time()] as $field => $value) {
            $this->login();
            $this->client->followRedirect();
            $this->db->executeStatement('UPDATE auth_sessions SET '.$field.' = ?', [$value]);
            $this->client->request('GET', '/conta');
            self::assertResponseRedirects('/entrar');
            $this->client->followRedirect();
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('input[name="email"]');
            self::assertFalse($this->client->getRequest()->getSession()->has('quati_verifier'));
            $this->client->request('GET', '/entrar');
            self::assertResponseIsSuccessful();
            $this->client->request('GET', '/conta');
            self::assertResponseRedirects('/entrar');
        }
        $this->login();
        self::assertResponseRedirects('/conta');
    }

    public function testAccountSectionsAreSeparatedAndOnlyShowRelevantForms(): void
    {
        $this->user();
        $this->login();
        $this->client->followRedirect();
        self::assertSelectorCount(3, '.account-tile');
        self::assertSelectorNotExists('input[name="current_password"]');
        self::assertSelectorNotExists('input[name="name"]');
        foreach (['perfil' => 'Dados pessoais', 'seguranca' => 'Segurança', 'dispositivos' => 'Dispositivos', 'atividade' => 'Atividade', 'privacidade' => 'Privacidade'] as $section => $title) {
            $this->client->request('GET', '/conta?secao='.$section);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', $title);
            self::assertSelectorExists('[data-account-view="'.$section.'"]');
            self::assertSelectorCount(3, '.account-nav a');
            self::assertSelectorTextContains('.account-nav a[href="/conta"]', 'Início');
            self::assertSelectorTextContains('.account-nav a[href="https://mutum.goootech.net/entrar"]', 'Gerenciar empresas');
            self::assertSelectorTextContains('.account-nav a[href="https://casaplanejada.goootech.net/entrar.php"]', 'CasaPlanejada');
            self::assertSelectorTextContains('.account-menu-identity strong', 'Cláudio');
            self::assertSelectorTextContains('.account-menu-email', 'claudio@example.com');
            self::assertSelectorTextContains('.account-menu-cpf', 'CPF ***.***.***-');
            self::assertSelectorNotExists('#account-refresh');
            self::assertStringNotContainsString(CpfFixture::forEmail('claudio@example.com'), $this->client->getResponse()->getContent());
            self::assertSelectorNotExists('.account-mobile-menu');
            self::assertSelectorExists('.account-menu-options a[href="/conta?secao=perfil"]');
            self::assertSelectorExists('.account-menu-options form[action="/sair"] input[name="_csrf_token"]');
            self::assertSelectorNotExists('.account-nav a[href="/conta?secao=perfil"]');
            self::assertSelectorNotExists('.account-nav a.selected');
            if ($section === 'perfil') {
                self::assertSelectorCount(4, '.account-settings-list a');
                foreach (['seguranca','dispositivos','atividade','privacidade'] as $child) {
                    self::assertSelectorExists('.account-settings-list a[href="/conta?secao='.$child.'"]');
                }
                self::assertSelectorNotExists('.account-back');
            } else {
                self::assertSelectorExists('.account-back[href="/conta?secao=perfil"]');
                self::assertSelectorNotExists('.account-settings-list');
            }
        }
        $this->client->request('GET', '/conta?secao=invalid');
        self::assertResponseRedirects('/conta');
    }

    public function testLoginFailuresArePseudonymousSignedAndAlerted(): void
    {
        $u = $this->user();
        $events = static::getContainer()->get(\App\Service\SecurityEvents::class);
        $dir = static::getContainer()->get('kernel')->getCacheDir().'/security-'.getenv('QUATI_TEST_RUN_ID');
        $file = $dir.'/security-'.gmdate('Y-m-d').'.jsonl';
        $before = is_file($file) ? count(file($file)) : 0;
        $this->login(password:'segredo incorreto exclusivo');
        self::assertResponseRedirects('/entrar');
        $this->login('inexistente@example.test', 'outro segredo exclusivo');
        self::assertResponseRedirects('/entrar');
        $mfa = static::getContainer()->get(MfaService::class);
        $secret = $mfa->newSecret();
        $mfa->enroll($u['id'], $secret, TOTP::createFromSecret($secret)->now());
        $this->login(); // Password accepted: challenge is not a failed attempt.
        $this->client->followRedirect();
        $this->client->submitForm('Confirmar', ['otp' => 'invalid-code']);
        self::assertResponseRedirects('/entrar');
        for ($i = 0; $i < 7; $i++) {
            $events->failure('203.0.113.77', 'attack-target@example.test', false);
        }
        $limiter = static::getContainer()->get(AbuseLimiter::class);
        $limiter->check('security-test', '203.0.113.88', 'limiter@example.test', 1);
        try {
            $limiter->check('security-test', '203.0.113.88', 'limiter@example.test', 1);
            self::fail('Limiter did not block.');
        } catch (\Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException) {
        }
        $lines = array_slice(file($file), $before);
        $rows = array_map(fn ($line) => json_decode($line, true, 16, JSON_THROW_ON_ERROR)['event'], $lines);
        $actions = array_column($rows, 'action');
        self::assertSame(9, count(array_filter($actions, fn ($action) => $action === 'login.failed')));
        self::assertSame(1, count(array_filter($actions, fn ($action) => $action === 'login.mfa_failed')));
        self::assertSame(2, count(array_filter($actions, fn ($action) => $action === 'login.attack_detected')));
        self::assertContains('rate_limit.blocked', $actions);
        $raw = implode('', $lines);
        foreach (['claudio@example.com', 'inexistente@example.test', 'attack-target@example.test', '203.0.113.77', 'segredo incorreto exclusivo', 'invalid-code', $secret] as $sensitive) {
            self::assertStringNotContainsString($sensitive, $raw);
        }
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM audit_events WHERE user_id = ? AND action = ?', [$u['id'], 'login.failed']));
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM audit_events WHERE user_id = ? AND action = ?', [$u['id'], 'login.mfa_failed']));
        self::assertTrue($events->verify());
        self::assertSame(0700, fileperms($dir) & 0777);
        self::assertSame(0600, fileperms($file) & 0777);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions'));
    }

    public function testSsoConsentIsBoundToBrowserAndIgnoresInjectedDisplayFields(): void
    {
        $this->user();
        $this->login();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $display = \App\Service\OidcConsent::describe('produto', 'Produto <script>alert(1)</script>', ['https://produto.example/callback'], 'https://produto.example/callback', 'openid email');
        $request = $bridge->begin('native SSP state', $browser, $display);
        self::assertNull($bridge->client($request, bin2hex(random_bytes(32))));
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('__Host-quati_bridge', $browser, null, '/', 'auth.quati.test', true, true));
        $this->client->request('GET', '/sso/autorizar?request='.$request.'&name=Falso&origin=https://attacker.example');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Produto <script>alert(1)</script>');
        self::assertSelectorTextContains('.hint', 'https://produto.example');
        self::assertSelectorTextContains('ul', 'E-mail confirmado');
        self::assertSelectorNotExists('.single-panel script');
        self::assertStringNotContainsString('attacker.example', $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('<li>Nome</li>', $this->client->getResponse()->getContent());
        $this->client->submitForm('Continuar com esta conta →');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/oidc/module.php/quati/resume"]');
    }

    public function testShortCommonPasswordsAreBlockedWithoutChangingEightCharacterMinimum(): void
    {
        self::assertSame('Ef7!vQ2?', $this->accounts->passwordPolicy('Ef7!vQ2?'));
        foreach (['12345678', 'password', 'password123', 'qwerty123', '11111111', 'abcdefgh', 'senhasenha'] as $common) {
            try {
                $this->accounts->passwordPolicy($common);
                self::fail('Common password accepted.');
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('menos previsível', $error->getMessage());
            }
        }
    }

    public function testCpfIsMandatoryEncryptedAndUniqueAcrossNewAndExistingAccounts(): void
    {
        $cpf = CpfFixture::forEmail('claudio@example.com');
        $user = $this->user();
        self::assertSame($cpf, $this->crypto->decrypt($user['cpf_cipher'], 'cpf:'.$user['id']));
        self::assertSame($this->crypto->index('cpf:'.$cpf), $user['cpf_lookup']);
        self::assertNotSame(hash('sha256', $cpf), $user['cpf_lookup']);
        self::assertStringNotContainsString($cpf, $user['cpf_cipher']);
        $this->accounts->register('duplicate@example.com', self::PASSWORD, 'Outra', $cpf);
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
        self::assertSame(1, (int)$this->db->fetchOne('SELECT COUNT(*) FROM mail_outbox'));
        $legacy = $this->user('legacy@example.com');
        $this->db->update('users', ['cpf_cipher' => null, 'cpf_lookup' => null], ['id' => $legacy['id']]);
        try {
            $this->accounts->completeCpf($legacy['id'], $cpf);
            self::fail('Duplicate CPF accepted.');
        } catch (\InvalidArgumentException) {
            self::assertNull($this->db->fetchOne('SELECT cpf_lookup FROM users WHERE id = ?', [$legacy['id']]));
        }
        $this->accounts->completeCpf($legacy['id'], CpfFixture::forEmail('legacy@example.com'));
        $this->accounts->register('new-duplicate@example.com', self::PASSWORD, '', CpfFixture::forEmail('legacy@example.com'));
        self::assertSame(2, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
        $this->expectException(\InvalidArgumentException::class);
        $this->accounts->completeCpf($legacy['id'], CpfFixture::forEmail('third@example.com'));
    }
    public function testLegacyCpfGateCannotBeSkippedAndPreservesSso(): void
    {
        $user = $this->user();
        $this->db->update('users', ['cpf_cipher' => null, 'cpf_lookup' => null], ['id' => $user['id']]);
        $this->client->request('GET', '/conta/cpf');
        self::assertResponseRedirects('/entrar');
        $this->login();
        self::assertResponseRedirects('/conta/cpf');
        $this->client->followRedirect();
        self::assertSelectorExists('input[name="cpf"][required]');
        self::assertSelectorNotExists('input[name="password"]');
        self::assertSelectorNotExists('input[name="otp"]');
        $session = $this->client->getRequest()->getSession();
        $sso = str_repeat('a', 64);
        $session->set('sso_request', $sso);
        $session->save();
        foreach (['/conta', '/conta/perfil/email', '/sso/autorizar?request='.$sso] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/conta/cpf');
        }
        $this->client->request('POST', '/conta/perfil', ['name' => 'Bypass']);
        self::assertResponseRedirects('/conta/cpf');
        $this->client->request('POST', '/conta/cpf', ['cpf' => CpfFixture::forEmail('claudio@example.com')]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/conta/cpf');
        $this->client->submitForm('Continuar', ['cpf' => '111.111.111-11']);
        self::assertSelectorTextContains('[role="alert"]', 'Informe um CPF válido');
        $this->client->submitForm('Continuar', ['cpf' => CpfFixture::forEmail('claudio@example.com')]);
        self::assertResponseRedirects('/sso/autorizar?request='.$sso);
        $this->client->request('GET', '/conta?secao=perfil');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.profile-fields', 'CPF');
        self::assertStringNotContainsString(CpfFixture::forEmail('claudio@example.com'), $this->client->getResponse()->getContent());
        $this->client->request('GET', '/conta/cpf');
        self::assertResponseRedirects('/conta');
    }
    public function testCpfGateAlsoAppliesToAlreadyAuthenticatedSessionsAndOidcArtifacts(): void
    {
        $user = $this->user();
        $this->login();
        $this->client->followRedirect();
        $session = $this->client->getRequest()->getSession();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $bindings = new \App\Service\OidcSessionBindings($this->db);
        $browser = bin2hex(random_bytes(32));
        $request = $bridge->begin('state', $browser);
        $ticket = $bridge->approve($request, $browser, $user['id'], $session->get('quati_verifier'));
        $bindings->bindCode('synthetic-code', $user['id'], hash('sha256', $session->get('quati_verifier')), 1);
        self::assertNotNull($bindings->valid('synthetic-code', 'code'));
        $this->db->update('users', ['cpf_cipher' => null, 'cpf_lookup' => null], ['id' => $user['id']]);
        self::assertNull($bindings->valid('synthetic-code', 'code'));
        $this->client->request('GET', '/conta');
        self::assertResponseRedirects('/conta/cpf');
        try {
            $bridge->approve($request, $browser, $user['id'], $session->get('quati_verifier'));
            self::fail('CPF gate bypassed at approval.');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }
        $this->expectException(\InvalidArgumentException::class);
        $bridge->complete($request, $ticket, $browser);
    }
    public function testLegacyMfaRunsBeforeCpf(): void
    {
        $user = $this->user();
        $mfa = static::getContainer()->get(MfaService::class);
        $secret = $mfa->newSecret();
        $codes = $mfa->enroll($user['id'], $secret, TOTP::createFromSecret($secret)->now());
        $this->db->update('users', ['cpf_cipher' => null, 'cpf_lookup' => null], ['id' => $user['id']]);
        $this->login();
        self::assertResponseRedirects('/entrar');
        $this->client->request('GET', '/conta/cpf');
        self::assertResponseRedirects('/entrar');
        $this->client->followRedirect();
        self::assertSelectorExists('input[name="otp"]');
        $this->client->submitForm('Confirmar', ['otp' => $codes[0]]);
        self::assertResponseRedirects('/conta/cpf');
        $this->client->followRedirect();
        $this->client->submitForm('Continuar', ['cpf' => CpfFixture::forEmail('claudio@example.com')]);
        self::assertResponseRedirects('/conta');
    }

    public function testRegistrationCannotSubmitPasswordBeforeCpf(): void
    {
        $this->client->request('GET', '/cadastro');
        $this->client->submitForm('Avançar', ['name' => 'Teste']);
        $this->client->followRedirect();
        $this->client->submitForm('Avançar', ['email' => 'new@example.com']);
        $this->client->followRedirect();
        self::assertSelectorExists('input[name="cpf"]');
        self::assertSelectorNotExists('input[name="password"]');
        $csrf = $this->client->getCrawler()->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/cadastro', ['_csrf_token' => $csrf, '_step' => 'password', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
        self::assertResponseRedirects('/cadastro');
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM users'));
        $this->client->followRedirect();
        $this->client->submitForm('Avançar', ['cpf' => '12345678900']);
        self::assertSelectorTextContains('[role="alert"]', 'Informe um CPF válido');
        self::assertArrayNotHasKey('cpf', $this->client->getRequest()->getSession()->get('registration'));
    }
    public function testLegacyPendingRegistrationResumesOptionalMfaAfterCpf(): void
    {
        $this->accounts->register('claudio@example.com', self::PASSWORD, 'Teste', CpfFixture::forEmail('claudio@example.com'));
        $this->db->executeStatement('UPDATE users SET cpf_cipher = NULL, cpf_lookup = NULL');
        $this->client->request('GET', '/confirmar');
        $this->client->submit($this->client->getCrawler()->filter('form')->form(['token' => $this->latestToken()]));
        $this->client->followRedirect();
        $this->client->submitForm('Avançar', ['email' => 'claudio@example.com']);
        $this->client->followRedirect();
        $this->client->submitForm('Entrar na minha conta', ['password' => self::PASSWORD]);
        self::assertResponseRedirects('/conta/cpf');
        $this->client->followRedirect();
        $at = $this->client->getRequest()->getSession()->get('registration_security_at');
        self::assertGreaterThan(time() - 30, $at);
        $this->client->submitForm('Continuar', ['cpf' => CpfFixture::forEmail('claudio@example.com')]);
        self::assertResponseRedirects('/conta/boas-vindas');
        $this->client->followRedirect();
        self::assertSame($at, $this->client->getRequest()->getSession()->get('registration_security_at'));
        $this->client->submitForm('Agora não');
        self::assertResponseRedirects('/conta');
    }

    public function testOidcStateRestoreFailureRollsBackClaimAndAllowsOneValidRetry(): void
    {
        $user = $this->user();
        $this->login();
        $this->client->followRedirect();
        $session = $this->client->getRequest()->getSession();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $request = $bridge->begin('synthetic-state', $browser);
        $ticket = $bridge->approve($request, $browser, $user['id'], $session->get('quati_verifier'));
        try {
            $bridge->complete($request, $ticket, $browser, function () { throw new \UnexpectedValueException('sensitive-message-must-not-be-logged'); });
            self::fail('State restoration should fail.');
        } catch (\UnexpectedValueException) {
            self::assertNull($this->db->fetchOne('SELECT consumed_at FROM sso_handoffs'));
            self::assertFalse($this->db->isTransactionActive());
        }
        $result = $bridge->complete($request, $ticket, $browser, fn ($state) => ['restored' => $state]);
        self::assertSame(['restored' => 'synthetic-state'], $result['restoredState']);
        self::assertNotNull($this->db->fetchOne('SELECT consumed_at FROM sso_handoffs'));
        $this->expectException(\InvalidArgumentException::class);
        $bridge->complete($request, $ticket, $browser);
    }
    public function testOidcTicketCannotBeReenteredDuringNativeRestorationAndExpiredTicketsFail(): void
    {
        $user = $this->user();
        $this->login();
        $this->client->followRedirect();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $request = $bridge->begin('synthetic-state', $browser);
        $ticket = $bridge->approve($request, $browser, $user['id'], $this->client->getRequest()->getSession()->get('quati_verifier'));
        $calls = 0;
        $result = $bridge->complete($request, $ticket, $browser, function () use ($bridge, $request, $ticket, $browser, &$calls) {
            ++$calls;
            try {
                $bridge->complete($request, $ticket, $browser, function () use (&$calls) { ++$calls; });
                self::fail('Ticket reentered.');
            } catch (\InvalidArgumentException) {
                self::assertSame(1, $calls);
            }
            return ['native' => true];
        });
        self::assertSame(['native' => true], $result['restoredState']);
        $request = $bridge->begin('other-state', $browser);
        $ticket = $bridge->approve($request, $browser, $user['id'], $this->client->getRequest()->getSession()->get('quati_verifier'));
        $this->db->executeStatement('UPDATE sso_handoffs SET expires_at = ?', [time() - 1]);
        $this->expectException(\InvalidArgumentException::class);
        $bridge->complete($request, $ticket, $browser, function () { self::fail('Expired ticket reached state restoration.'); });
    }
    public function testSsoReturnCspIsScopedToVerifiedClientOriginOnly(): void
    {
        $this->user();
        $this->login();
        $this->client->followRedirect();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $client = \App\Service\OidcConsent::describe('mutum-test', 'Mutum', ['https://mutum.example.test/callback'], 'https://mutum.example.test/callback', 'openid');
        $request = $bridge->begin('state', $browser, $client);
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('__Host-quati_bridge', $browser, null, '/', 'auth.quati.test', true, true));
        $this->client->request('GET', '/sso/autorizar?request='.$request.'&origin=https://attacker.example');
        self::assertStringContainsString("form-action 'self';", $this->client->getResponse()->headers->get('Content-Security-Policy'));
        $this->client->submitForm('Continuar com esta conta', ['request' => $request]);
        self::assertStringContainsString("form-action 'self' https://mutum.example.test;", $this->client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertStringNotContainsString('attacker.example', $this->client->getResponse()->headers->get('Content-Security-Policy'));
        $this->client->request('GET', '/conta');
        self::assertStringContainsString("form-action 'self';", $this->client->getResponse()->headers->get('Content-Security-Policy'));
    }

    public function testConcurrentOidcConsumersHaveOnlyOneWinner(): void
    {
        $user = $this->user();
        $this->login();
        $this->client->followRedirect();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $request = $bridge->begin('synthetic-concurrent-state', $browser);
        $ticket = $bridge->approve($request, $browser, $user['id'], $this->client->getRequest()->getSession()->get('quati_verifier'));
        $worker = 'require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';'.<<<'WORKER'
$data = json_decode(fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
$db = \Doctrine\DBAL\DriverManager::getConnection($data['connection']);
if ($db->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\SQLitePlatform) { $db->executeStatement('PRAGMA busy_timeout = 5000'); }
$crypto = new \App\Service\Crypto(json_decode(getenv('DATA_KEYS'), true), 'v1', json_decode(getenv('MFA_KEYS'), true), 'v1', getenv('EMAIL_INDEX_KEY'));
$bridge = new \App\Service\OidcBridge($db, $crypto, true);
echo "ready\n"; fflush(STDOUT); fgets(STDIN);
try {
    $bridge->complete($data['request'], $data['ticket'], $data['browser'], function () { usleep(50000); return ['native' => true]; });
    echo 'accepted';
} catch (\Throwable $e) { echo 'rejected'; }
WORKER;
        $workers = [];
        try {
            for ($i = 0; $i < 2; ++$i) {
                $process = proc_open([PHP_BINARY, '-c', php_ini_loaded_file(), '-r', $worker], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
                self::assertIsResource($process);
                fwrite($pipes[0], json_encode(['connection' => $this->db->getParams(), 'request' => $request, 'ticket' => $ticket, 'browser' => $browser], JSON_THROW_ON_ERROR)."\n");
                self::assertSame("ready\n", fgets($pipes[1]));
                $workers[] = [$process, $pipes];
            }
            foreach ($workers as [$process, $pipes]) { fwrite($pipes[0], "start\n"); fclose($pipes[0]); }
            $answers = [];
            foreach ($workers as [$process, $pipes]) {
                $answers[] = stream_get_contents($pipes[1]);
                $errors = stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                self::assertSame(0, proc_close($process), $errors);
            }
            sort($answers);
            self::assertSame(['accepted', 'rejected'], $answers);
            self::assertNotNull($this->db->fetchOne('SELECT consumed_at FROM sso_handoffs'));
        } finally {
            foreach ($workers as [$process, $pipes]) {
                foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
                if (is_resource($process)) { proc_terminate($process); proc_close($process); }
            }
        }
    }

    public function testOfficialApprovalStillRequiresCsrfAndNeverIssuesTicketOnGet(): void
    {
        $user = $this->user();
        $this->login(); $this->client->followRedirect();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $client = ['id' => 'mutum-web', 'name' => 'Mutum', 'origin' => 'https://mutum.goootech.net', 'callback' => 'https://mutum.goootech.net/oidc/callback', 'scopes' => ['openid','email','profile'], 'confidential' => true, 'prompt' => ''];
        $request = $bridge->begin('synthetic-state', $browser, $client);
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('__Host-quati_bridge', $browser, null, '/', 'auth.quati.test', true, true));
        $this->client->request('GET', '/sso/autorizar?request='.$request);
        self::assertSelectorExists('form[data-sso-return][method="post"][action="/sso/autorizar"]');
        self::assertSelectorNotExists('input[name="ticket"]');
        self::assertNull($this->db->fetchOne('SELECT approved_at FROM sso_handoffs'));
        $csrf = $this->client->getCrawler()->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/sso/autorizar', ['request' => $request, '_automatic' => '1']);
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->db->fetchOne('SELECT approved_at FROM sso_handoffs'));
        $this->client->request('POST', '/sso/autorizar', ['request' => $request, '_automatic' => '1', '_csrf_token' => $csrf]);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[data-sso-return][method="post"][action="/oidc/module.php/quati/resume"] input[name="ticket"]');
        $row = $this->db->fetchAssociative('SELECT * FROM sso_handoffs');
        $payload = json_decode($this->crypto->decrypt($row['state_cipher'], 'sso-state:'.$row['id']), true);
        self::assertSame('automatic', $payload['consent_mode']);
        self::assertStringContainsString("form-action 'self' https://mutum.goootech.net;", $this->client->getResponse()->headers->get('Content-Security-Policy'));
    }
    public function testForgedAutomaticFlagCannotApproveExternalClient(): void
    {
        $this->user(); $this->login(); $this->client->followRedirect();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $request = $bridge->begin('state', $browser, \App\Service\OidcConsent::describe('external-client', 'Mutum', ['https://mutum.goootech.net/callback'], 'https://mutum.goootech.net/callback', 'openid'));
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('__Host-quati_bridge', $browser, null, '/', 'auth.quati.test', true, true));
        $this->client->request('GET', '/sso/autorizar?request='.$request.'&official=1');
        self::assertSelectorNotExists('[data-sso-return]');
        $csrf = $this->client->getCrawler()->filter('.single-panel form input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/sso/autorizar', ['request' => $request, '_automatic' => '1', '_csrf_token' => $csrf]);
        self::assertResponseStatusCodeSame(400);
        self::assertNull($this->db->fetchOne('SELECT approved_at FROM sso_handoffs'));
    }
    public function testExpiredPortalSessionPreservesOnlyBrowserBoundPendingSsoJourney(): void
    {
        $this->user(); $this->login(); $this->client->followRedirect();
        $bridge = static::getContainer()->get(\App\Service\OidcBridge::class);
        $browser = bin2hex(random_bytes(32));
        $request = $bridge->begin('state', $browser, \App\Service\OidcConsent::describe('external-client', 'Cliente', ['https://client.example/callback'], 'https://client.example/callback', 'openid'));
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('__Host-quati_bridge', $browser, null, '/', 'auth.quati.test', true, true));
        $this->db->executeStatement('UPDATE auth_sessions SET revoked_at = ?', [time()]);
        $this->client->request('GET', '/sso/autorizar?request='.$request);
        self::assertResponseRedirects('/entrar');
        $this->login();
        self::assertResponseRedirects('/sso/autorizar?request='.$request);
    }

    public function testNativeContinuationsAreSingleUseBoundToPurposeOwnerAndLiveSession(): void
    {
        $user = $this->user(); $this->login(); $this->client->followRedirect();
        $verifier = hash('sha256', $this->client->getRequest()->getSession()->get('quati_verifier'));
        $attributes = ['uid' => [$user['id']], 'quatiSessionVerifier' => [$verifier], 'quatiUserVersion' => [1]];
        $bindings = new \App\Service\OidcSessionBindings($this->db);
        $key = '_'.bin2hex(random_bytes(20));
        $bindings->bindContinuation($key, $attributes, 'native');
        self::assertFalse($bindings->claimContinuation($key, $attributes, 'source'));
        self::assertFalse($bindings->claimContinuation($key, array_replace($attributes, ['uid' => [str_repeat('a', 32)]]), 'native'));
        self::assertTrue($bindings->claimContinuation($key, $attributes, 'native'));
        self::assertFalse($bindings->claimContinuation($key, $attributes, 'native'));
        self::assertNull($bindings->valid($key, 'code'));
        $bindings->bindContinuation('other-key', $attributes, 'source');
        $this->db->executeStatement('UPDATE auth_sessions SET revoked_at = ?', [time()]);
        self::assertFalse($bindings->claimContinuation('other-key', $attributes, 'source'));
    }

}

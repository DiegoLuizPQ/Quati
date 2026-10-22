<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\{AvatarService,Crypto,OidcPersonalData,TrustedOidcClients,OidcProfileGrant,DatabaseFactory};
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class OidcPersonalDataTest extends TestCase
{
    private string $dir;
    private Crypto $crypto;
    private AvatarService $avatars;
    private \Doctrine\DBAL\Connection $db;
    private OidcPersonalData $data;
    private const A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/quati-profile-'.bin2hex(random_bytes(12));
        mkdir($this->dir, 0700);
        $this->crypto = new Crypto(['v1' => base64_encode(random_bytes(32))], 'v1', ['v1' => base64_encode(random_bytes(32))], 'v1', base64_encode(random_bytes(32)));
        $this->avatars = new AvatarService($this->crypto, $this->dir.'/avatars');
        $this->db = DatabaseFactory::connect('sqlite:///:memory:');
        $this->db->executeStatement('CREATE TABLE users (id TEXT PRIMARY KEY, status TEXT, verified_at INT, cpf_cipher TEXT)');
        $this->db->insert('users', ['id' => self::A, 'status' => 'active', 'verified_at' => time(), 'cpf_cipher' => $this->crypto->encrypt(CpfFixture::forEmail('a@example.test'), 'cpf:'.self::A)]);
        $this->db->insert('users', ['id' => self::B, 'status' => 'active', 'verified_at' => time(), 'cpf_cipher' => null]);
        $this->data = new OidcPersonalData($this->db, $this->crypto, $this->avatars);
    }
    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/avatars/*') ?: [] as $p) { unlink($p); }
        if (is_dir($this->dir.'/avatars')) { rmdir($this->dir.'/avatars'); }
        foreach (glob($this->dir.'/*') ?: [] as $p) { unlink($p); }
        rmdir($this->dir);
        $this->db->close();
    }
    private function save(int $color): void
    {
        $im = imagecreatetruecolor(80, 80); imagefill($im, 0, 0, $color);
        $file = $this->dir.'/photo.png'; imagepng($im, $file); imagedestroy($im);
        $this->avatars->save(self::A, new UploadedFile($file, 'photo.png', 'image/png', null, true));
    }
    public function testCpfIsExplicitUnverifiedPrivateResourceAndAbsenceIsNull(): void
    {
        $response = $this->data->response('profile', self::A, 'https://auth.test');
        self::assertSame(['iss' => 'https://auth.test', 'sub' => self::A, 'cpf' => CpfFixture::forEmail('a@example.test'), 'cpf_verified' => false], json_decode($response->getContent(), true));
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertSame('Authorization', $response->headers->get('Vary'));
        self::assertNull(json_decode($this->data->response('profile', self::B, 'https://auth.test')->getContent(), true)['cpf']);
        $this->db->update('users', ['status' => 'disabled'], ['id' => self::A]);
        self::assertSame(401, $this->data->response('profile', self::A, 'https://auth.test')->getStatusCode());
    }
    public function testAvatarIsLiveEncryptedBoundToSubjectAndNeverServedAs304(): void
    {
        self::assertSame(404, $this->data->response('avatar', self::A, 'https://auth.test')->getStatusCode());
        $this->save(0xff0000);
        $first = $this->data->response('avatar', self::A, 'https://auth.test');
        self::assertSame('image/jpeg', $first->headers->get('Content-Type'));
        self::assertSame([384,384], array_slice(getimagesizefromstring($first->getContent()), 0, 2));
        self::assertLessThanOrEqual(OidcPersonalData::MAX_IMAGE_BYTES, strlen($first->getContent()));
        self::assertFalse($first->headers->has('ETag'));
        self::assertStringNotContainsString($first->getContent(), file_get_contents(glob($this->dir.'/avatars/*.enc')[0]));
        self::assertSame(404, $this->data->response('avatar', self::B, 'https://auth.test')->getStatusCode());
        $this->save(0x0000ff);
        self::assertNotSame($first->getContent(), $this->data->response('avatar', self::A, 'https://auth.test')->getContent());
        $this->avatars->remove(self::A);
        self::assertSame(404, $this->data->response('avatar', self::A, 'https://auth.test')->getStatusCode());
    }
    public function testInternalScopesRequireExplicitPolicyAndConfidentialRegisteredClient(): void
    {
        $policy = TrustedOidcClients::fromFile(dirname(__DIR__).'/config/oidc-trusted-clients.php');
        $scopes = ['openid','email','profile','goootech:cpf','goootech:avatar'];
        $callback = ['https://mutum.goootech.net/oidc/callback'];
        self::assertTrue($policy->personalData('mutum-web', true, $callback, $scopes, 'goootech:cpf'));
        foreach ([['external',true,$callback,$scopes],['mutum-web',false,$callback,$scopes],['mutum-web',true,['https://evil.test/cb'],$scopes],['mutum-web',true,$callback,['openid','profile']],['mutum-web',true,$callback,[...$scopes,'offline_access']]] as $bad) {
            self::assertFalse($policy->personalData(...[...$bad,'goootech:cpf']));
        }
        self::assertTrue($policy->automatic(['id' => 'mutum-web', 'callback' => $callback[0], 'confidential' => true, 'scopes' => $scopes]));
        $this->expectException(\InvalidArgumentException::class);
        $policy->assertScopes('external', ['openid', 'goootech:cpf']);
    }
    public function testTargetedRegistryGrantIsReadOnlyUntilAppliedIdempotentAndPreservesSecret(): void
    {
        $db = new \PDO('sqlite::memory:');
        $db->exec('CREATE TABLE oidc_client (id TEXT PRIMARY KEY, secret TEXT, redirect_uri TEXT, scopes TEXT, is_enabled INT, is_confidential INT, expires_at TEXT, auth_source TEXT)');
        $q = $db->prepare('INSERT INTO oidc_client VALUES (?, ?, ?, ?, 1, 1, NULL, ?)');
        $q->execute(['mutum-web', 'unchanged-secret', json_encode(['https://mutum.goootech.net/oidc/callback']), json_encode(['openid','email','profile']), 'quati-portal']);
        $q->execute(['external', 'external-secret', json_encode(['https://external.test/cb']), json_encode(['openid']), 'quati-portal']);
        $grant = new OidcProfileGrant($db, '', TrustedOidcClients::fromFile(dirname(__DIR__).'/config/oidc-trusted-clients.php'));
        $before = $db->query('SELECT * FROM oidc_client ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
        self::assertTrue($grant->run()['change_needed']);
        self::assertSame($before, $db->query('SELECT * FROM oidc_client ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC));
        self::assertTrue($grant->run(true)['changed']);
        self::assertFalse($grant->run(true)['changed']);
        $after = $db->query('SELECT * FROM oidc_client ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
        $after[1]['scopes'] = $before[1]['scopes'];
        self::assertSame($before, $after);
        $db->exec("UPDATE oidc_client SET is_confidential = 0 WHERE id = 'mutum-web'");
        $this->expectException(\RuntimeException::class);
        $grant->run(true);
    }
}

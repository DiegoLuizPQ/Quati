<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
require dirname(__DIR__).'/oidc/vendor/autoload.php';
require __DIR__.'/innodb-fixture.php';
$data = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$root = dirname(__DIR__);
$jwt = (new Lcobucci\JWT\Token\Parser(new Lcobucci\JWT\Encoding\JoseEncoder()))->parse($data['token']);
$jti = $jwt->claims()->get('jti');
if ($data['action'] === 'stored-cpf') {
    if (!preg_match('/^[0-9]{11}$/D', $data['cpf'] ?? '')) {
        throw new RuntimeException('invalid_synthetic_cpf');
    }
    $db = continuityTestPdo('native');
    $found = false;
    foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $table)) {
            throw new RuntimeException('invalid_fixture_table');
        }
        $rows = $db->query('SELECT * FROM `'.$table.'`');
        while ($row = $rows->fetch(PDO::FETCH_NUM)) {
            foreach ($row as $value) {
                if (is_resource($value)) {
                    $value = stream_get_contents($value);
                }
                if (is_string($value) && str_contains($value, $data['cpf'])) {
                    $found = true;
                }
            }
        }
    }
    echo json_encode(['contains_cpf' => $found], JSON_THROW_ON_ERROR);
    exit;
}
if (in_array($data['action'], ['issuer','audience','subject','expired','scope'], true)) {
    $config = Lcobucci\JWT\Configuration::forAsymmetricSigner(new Lcobucci\JWT\Signer\Rsa\Sha256(), Lcobucci\JWT\Signer\Key\InMemory::file($root.'/oidc/var/cert/oidc_module.key'), Lcobucci\JWT\Signer\Key\InMemory::file($root.'/oidc/var/cert/oidc_module.crt'));
    $now = new DateTimeImmutable();
    $builder = $config->builder()->issuedBy($data['action'] === 'issuer' ? 'https://wrong.invalid' : $jwt->claims()->get('iss'))->permittedFor($data['action'] === 'audience' ? 'test-external' : $jwt->claims()->get('aud')[0])->relatedTo($data['action'] === 'subject' ? str_repeat('b', 32) : $jwt->claims()->get('sub'))->identifiedBy($jti)->issuedAt($now->modify('-10 minutes'))->canOnlyBeUsedAfter($now->modify('-10 minutes'))->expiresAt($data['action'] === 'expired' ? $now->modify('-1 minute') : $now->modify('+2 minutes'))->withClaim('scopes', $data['action'] === 'scope' ? ['openid','email','profile','goootech:cpf','goootech:avatar'] : $jwt->claims()->get('scopes'));
    echo json_encode(['token' => $builder->getToken($config->signer(), $config->signingKey())->toString()], JSON_THROW_ON_ERROR);
} else {
    $db = continuityTestPdo('native');
    if ($data['action'] === 'revoke-token') {
        $q = $db->prepare('UPDATE oidc_access_token SET is_revoked = 1 WHERE id = ?');
        $q->execute([$jti]);
    } elseif (in_array($data['action'], ['disable-client','enable-client'], true)) {
        $q = $db->prepare('UPDATE oidc_client SET is_enabled = ? WHERE id = ?');
        $q->execute([$data['action'] === 'enable-client' ? 1 : 0, 'mutum-web']);
    } elseif ($data['action'] === 'expire-binding') {
        $db = continuityTestPdo('central');
        $q = $db->prepare('UPDATE oidc_session_bindings SET expires_at = ? WHERE verifier = ? AND purpose = ?');
        $q->execute([time() - 1, hash('sha256', $jti), 'access']);
    } else {
        throw new RuntimeException('Invalid synthetic fault.');
    }
    echo '{"ok":true}';
}

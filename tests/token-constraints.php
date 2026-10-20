<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
// Synthetic protocol attack fixtures. All parsing/signature verification is delegated to lcobucci/jwt.
require dirname(__DIR__).'/oidc/vendor/autoload.php';
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Validation\Constraint\{SignedWith,IssuedBy,PermittedFor,StrictValidAt};
use Lcobucci\Clock\SystemClock;

$config = Configuration::forAsymmetricSigner(new Sha256(), InMemory::file(dirname(__DIR__).'/oidc/var/cert/oidc_module.key'), InMemory::file(dirname(__DIR__).'/oidc/var/cert/oidc_module.crt'));
$now = new DateTimeImmutable();
$constraints = [new SignedWith($config->signer(), $config->verificationKey()),new IssuedBy('https://localhost:18443'),new PermittedFor('test-rp'),new StrictValidAt(SystemClock::fromUTC())];
$make = fn (string $issuer, string $aud, DateTimeImmutable $exp) => $config->builder()->issuedBy($issuer)->permittedFor($aud)->issuedAt($now->modify('-10 minutes'))->canOnlyBeUsedAfter($now->modify('-10 minutes'))->expiresAt($exp)->relatedTo('synthetic-user')->getToken($config->signer(), $config->signingKey());
$good = $make('https://localhost:18443', 'test-rp', $now->modify('+5 minutes'));
if (!$config->validator()->validate($good, ...$constraints)) {
    throw new RuntimeException('Fixture válido rejeitado.');
}
$cases = [$make('https://attacker.invalid', 'test-rp', $now->modify('+5 minutes')),$make('https://localhost:18443', 'other-client', $now->modify('+5 minutes')),$make('https://localhost:18443', 'test-rp', $now->modify('-1 minute'))];
foreach ($cases as $token) {
    if ($config->validator()->validate($token, ...$constraints)) {
        throw new RuntimeException('Claim inválido foi aceito.');
    }
}
$parts = explode('.', $good->toString());
$parts[0] = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=');
$parts[2] = '';
try {
    $none = $config->parser()->parse(implode('.', $parts));
    if ($config->validator()->validate($none, ...$constraints)) {
        throw new LogicException('alg none aceito.');
    }
} catch (Lcobucci\JWT\Exception) {
}
echo "Token válido aceito; issuer, audience, expiração e alg=none rejeitados.\n";

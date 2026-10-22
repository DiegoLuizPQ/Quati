<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
// CLI-only verifier for synthetic localhost test tokens. Never exposed as a web endpoint.
require dirname(__DIR__).'/oidc/vendor/autoload.php';
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Validation\Constraint\{SignedWith,IssuedBy,PermittedFor,StrictValidAt};
use Lcobucci\Clock\SystemClock;

$data = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$config = Configuration::forAsymmetricSigner(new Sha256(), InMemory::file(dirname(__DIR__).'/oidc/var/cert/oidc_module.key'), InMemory::file(dirname(__DIR__).'/oidc/var/cert/oidc_module.crt'));
$token = $config->parser()->parse($data['id_token']);
$config->validator()->assert($token, new SignedWith($config->signer(), $config->verificationKey()), new IssuedBy('https://localhost:18443'), new PermittedFor(in_array($data['audience'] ?? 'test-rp', ['test-rp','test-rp-two','test-external','mutum-web'], true) ? ($data['audience'] ?? 'test-rp') : 'invalid'), new StrictValidAt(SystemClock::fromUTC()));
if ($token->headers()->get('alg') !== 'RS256' || !hash_equals($data['nonce'], (string)$token->claims()->get('nonce'))) {
    throw new RuntimeException('Token inválido.');
}
echo json_encode(['iss' => $token->claims()->get('iss'),'sub' => $token->claims()->get('sub')], JSON_THROW_ON_ERROR);

<?php

declare(strict_types=1);

use App\Service\GoogleOidc;
use Firebase\JWT\JWT;

require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/backend/src/Service/GoogleOidc.php';

$id = 'test.apps.googleusercontent.com';
$provider = new GoogleOidc('https://auth.quati.test', $id, 'test-only', true);
$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$rsa = openssl_pkey_get_details($key)['rsa'];
$jwks = ['keys' => [['kty'=>'RSA','alg'=>'RS256','use'=>'sig','kid'=>'test',
    'n'=>JWT::urlsafeB64Encode($rsa['n']), 'e'=>JWT::urlsafeB64Encode($rsa['e'])]]];
$claims = ['sub'=>'012345','email'=>'demo@gmail.com','email_verified'=>true,'iss'=>'https://accounts.google.com',
    'aud'=>$id,'exp'=>time()+300,'iat'=>time(),'nonce'=>'local'];
$token = static fn (array $changes) => JWT::encode($changes + $claims, $key, 'RS256', 'test');
foreach ([[], ['email'=>'demo@hotmail.com'], ['email'=>'a@example.test','hd'=>'example.test']] as $change) {
    $result = $provider->identity($token($change), $jwks, 'local');
    if ($result['sub'] !== '012345' || $result['email'] !== ($change['email'] ?? $claims['email'])) {
        throw new RuntimeException('Identidade divergente.');
    }
}
foreach ([['sub'=>''],['email_verified'=>false,'email'=>'demo@hotmail.com'],['email_verified'=>'true'],['iss'=>'other'],['aud'=>'other'],
    ['azp'=>'other'],['nonce'=>'other'],['exp'=>time()-100],['exp'=>null],['iat'=>time()-720],['iat'=>null]] as $changes) {
    try {
        $provider->identity($token($changes), $jwks, 'local');
    } catch (UnexpectedValueException $e) {
        continue;
    }
    throw new RuntimeException('Aceitou campo inválido: '.key($changes));
}
$bad = $token([]);
$pos = strrpos($bad, '.') + 1;
$bad[$pos] = $bad[$pos] === 'A' ? 'B' : 'A';
try {
    $provider->identity($bad, $jwks, 'local');
    throw new RuntimeException('Assinatura incorreta aceita.');
} catch (Firebase\JWT\SignatureInvalidException $e) {
    echo "OK · assinatura, emissor, destinatário, expiração, nonce, e-mail, sub e domínio.\n";
}

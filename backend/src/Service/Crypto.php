<?php

declare(strict_types=1);

namespace App\Service;

/** Only a versioned envelope around native Sodium AEAD, with purpose/subject binding. */
final class Crypto
{
    public function __construct(private array $dataKeys, private string $dataActive, private array $mfaKeys, private string $mfaActive, private string $indexKey)
    {
        foreach ([$dataKeys,$mfaKeys] as $ring) {
            foreach ($ring as $id => $key) {
                if (!preg_match('/^[a-zA-Z0-9_-]{1,32}$/', (string)$id) || strlen($this->key($key)) !== 32) {
                    throw new \RuntimeException('Chave inválida.');
                }
            }
        }
        if (!isset($dataKeys[$dataActive],$mfaKeys[$mfaActive]) || strlen($this->key($indexKey)) !== 32) {
            throw new \RuntimeException('Configuração de chaves inválida.');
        }
        $all = [...array_values($dataKeys),...array_values($mfaKeys),$indexKey];
        if (count(array_unique($all)) !== count($all)) {
            throw new \RuntimeException('As chaves de finalidades diferentes devem ser distintas.');
        }
    }
    private function key(string $value): string
    {
        $k = base64_decode($value, true);
        if ($k === false || strlen($k) !== 32) {
            throw new \RuntimeException('Chave inválida.');
        }return $k;
    }
    public function encrypt(string $plain, string $context, bool $mfa = false): string
    {
        $id = $mfa ? $this->mfaActive : $this->dataActive;
        $ring = $mfa ? $this->mfaKeys : $this->dataKeys;
        $n = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        return json_encode(['v' => 1,'kid' => $id,'n' => base64_encode($n),'c' => base64_encode(sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $context, $n, $this->key($ring[$id])))], JSON_THROW_ON_ERROR);
    }
    public function decrypt(string $envelope, string $context, bool $mfa = false): string
    {
        $a = json_decode($envelope, true, 8, JSON_THROW_ON_ERROR);
        $ring = $mfa ? $this->mfaKeys : $this->dataKeys;
        if (($a['v'] ?? null) !== 1 || !isset($ring[$a['kid'] ?? ''])) {
            throw new \RuntimeException('Envelope inválido.');
        }
        $n = base64_decode($a['n'], true);
        $c = base64_decode($a['c'], true);
        if ($n === false || strlen($n) !== 24 || $c === false) {
            throw new \RuntimeException('Envelope inválido.');
        }
        $p = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($c, $context, $n, $this->key($ring[$a['kid']]));
        if ($p === false) {
            throw new \RuntimeException('Falha na integridade do dado.');
        }return $p;
    }
    public function lookup(string $email): string
    {
        return $this->index('email:'.$this->normalizeEmail($email));
    }
    public function index(string $value): string
    {
        return hash_hmac('sha256', $value, $this->key($this->indexKey));
    }
    public function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim(\Normalizer::normalize($email, \Normalizer::FORM_C) ?: $email), 'UTF-8');
    }
}

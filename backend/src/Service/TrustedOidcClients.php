<?php

declare(strict_types=1);

namespace App\Service;

final class TrustedOidcClients
{
    public function __construct(private array $clients)
    {
        foreach ($clients as $id => $rule) {
            if (!is_string($id) || !preg_match('/^[a-z0-9_-]{3,64}$/D', $id) || !is_array($rule) || empty($rule['redirect_uris']) || !is_array($rule['redirect_uris']) || empty($rule['scopes']) || !is_array($rule['scopes']) || !in_array('openid', $rule['scopes'], true) || array_diff($rule['scopes'], ['openid', 'email', 'profile'])) {
                throw new \RuntimeException('Política OIDC inválida.');
            }
            foreach ($rule['redirect_uris'] as $uri) {
                if (!is_string($uri) || !filter_var($uri, FILTER_VALIDATE_URL) || parse_url($uri, PHP_URL_SCHEME) !== 'https' || parse_url($uri, PHP_URL_USER) !== null || parse_url($uri, PHP_URL_FRAGMENT) !== null || str_contains($uri, '*')) {
                    throw new \RuntimeException('Callback confiável inválido.');
                }
            }
        }
    }
    public static function fromFile(string $file): self
    {
        $clients = require $file;
        if (!is_array($clients)) {
            throw new \RuntimeException('Política OIDC inválida.');
        }
        return new self($clients);
    }
    public function configuration(): array
    {
        return $this->clients;
    }
    public function automatic(array $client): bool
    {
        $rule = $this->clients[$client['id'] ?? ''] ?? null;
        if ($rule === null) {
            return false;
        }
        if (($client['confidential'] ?? false) !== true || !in_array($client['callback'] ?? '', $rule['redirect_uris'] ?? [], true) || empty($client['scopes']) || array_diff($client['scopes'], $rule['scopes'] ?? [])) {
            throw new \InvalidArgumentException('Produto ou permissões não autorizados.');
        }
        return ($client['prompt'] ?? '') !== 'consent';
    }
}

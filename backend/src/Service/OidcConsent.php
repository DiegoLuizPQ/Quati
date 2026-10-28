<?php

declare(strict_types=1);

namespace App\Service;

/** Build the display only from a registered client and an exactly matched callback. */
final class OidcConsent
{
    public static function describe(string $id, string $name, array $callbacks, string $callback, string $scope): array
    {
        $parts = parse_url($callback);
        $scopes = array_values(array_unique(preg_split('/\s+/', trim($scope)) ?: []));
        if ($id === '' || trim($name) === '' || mb_strlen($name) > 120 || !in_array($callback, $callbacks, true) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || !in_array('openid', $scopes, true) || array_diff($scopes, array_merge(['openid', 'email', 'profile'], OidcPersonalData::SCOPES, OidcContinuityPolicy::scopes()))) {
            throw new \InvalidArgumentException('Solicitação de produto inválida.');
        }
        $claims = ['Identificador da conta'];
        if (in_array('email', $scopes, true)) {
            $claims[] = 'E-mail confirmado';
        }
        if (in_array('profile', $scopes, true)) {
            $claims[] = 'Nome';
        }
        if (in_array('goootech:cpf', $scopes, true)) {
            $claims[] = 'CPF cadastrado (sem verificação documental)';
        }
        if (in_array('goootech:avatar', $scopes, true)) {
            $claims[] = 'Foto do perfil';
        }
        if (in_array(OidcContinuityPolicy::SCOPE, $scopes, true)) {
            $claims[] = 'Continuidade da sessão';
        }
        return ['id' => $id, 'name' => $name, 'origin' => 'https://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''), 'claims' => $claims];
    }
}

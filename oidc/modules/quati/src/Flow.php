<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati;

use App\Service\OidcConsent;
use SimpleSAML\Auth\State;
use SimpleSAML\Module\oidc\Repositories\ClientRepository;
use SimpleSAML\Module\oidc\Services\Container;
use SimpleSAML\Utils\HTTP;

final class Flow
{
    public static function describe(array $parameters, array $ctx): array
    {
        foreach ($parameters as $value) {
            if (!is_string($value)) {
                throw new \InvalidArgumentException('Solicitação inválida.');
            }
        }
        $client = (new Container())->get(ClientRepository::class)->findById($parameters['client_id'] ?? '');
        if (!$client || !$client->isEnabled() || $client->isExpired()) {
            throw new \RuntimeException('Produto indisponível.');
        }
        $display = OidcConsent::describe($client->getIdentifier(), $client->getName(), $client->getRedirectUris(), $parameters['redirect_uri'] ?? '', $parameters['scope'] ?? '');
        $scopes = array_values(array_unique(preg_split('/\s+/', trim($parameters['scope'] ?? '')) ?: []));
        if (array_diff($scopes, $client->getScopes())) {
            throw new \InvalidArgumentException('Permissões não autorizadas.');
        }
        $ctx['trusted']->assertScopes($client->getIdentifier(), $scopes);
        ksort($parameters);
        return $display + ['callback' => $parameters['redirect_uri'], 'rp_state' => $parameters['state'] ?? '', 'scopes' => $scopes, 'prompt' => $parameters['prompt'] ?? '', 'confidential' => $client->isConfidential(), 'request_key' => $ctx['crypto']->index('oidc-authorization:'.json_encode($parameters, JSON_THROW_ON_ERROR))];
    }
    public static function start(array &$state, array $parameters, string $mode, array $ctx): void
    {
        $display = self::describe($parameters, $ctx);
        // Evaluate before producing an authorization handoff, including for cached OP sessions.
        $ctx['trusted']->automatic($display);
        $state['quati:source'] = 'quati-portal';
        $state['quati:mode'] = $mode;
        $state['quati:request_key'] = $display['request_key'];
        $id = State::saveState($state, 'quati:portal', true);
        $browser = bin2hex(random_bytes(32));
        $request = $ctx['bridge']->begin($id, $browser, $display);
        $ctx['diagnostics']->record($request, 'state_saved', 'success');
        setcookie('__Host-quati_bridge', $browser, ['expires' => time() + 600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        (new HTTP())->redirectTrustedURL($ctx['origin'].'/sso/autorizar', ['request' => $request]);
    }
}

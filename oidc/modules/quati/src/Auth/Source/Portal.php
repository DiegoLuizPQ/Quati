<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati\Auth\Source;

use SimpleSAML\Auth\{Source,State};
use SimpleSAML\Utils\HTTP;

final class Portal extends Source
{
    public function authenticate(array &$state): void
    {
        $ctx = require dirname(__DIR__, 3).'/bootstrap.php';
        $state['quati:source'] = $this->authId;
        $id = State::saveState($state, 'quati:portal', true);
        $browser = bin2hex(random_bytes(32));
        $query = \Symfony\Component\HttpFoundation\Request::createFromGlobals()->query;
        $container = new \SimpleSAML\Module\oidc\Services\Container();
        $client = $container->get(\SimpleSAML\Module\oidc\Repositories\ClientRepository::class)->findById((string)$query->get('client_id', ''));
        if (!$client || !$client->isEnabled()) {
            throw new \RuntimeException('Produto indisponível.');
        }
        $display = \App\Service\OidcConsent::describe($client->getIdentifier(), $client->getName(), $client->getRedirectUris(), (string)$query->get('redirect_uri', ''), (string)$query->get('scope', ''));
        $request = $ctx['bridge']->begin($id, $browser, $display);
        $ctx['diagnostics']->record($request, 'state_saved', 'success');
        setcookie('__Host-quati_bridge', $browser, ['expires' => time() + 600,'path' => '/','secure' => true,'httponly' => true,'samesite' => 'Lax']);
        (new HTTP())->redirectTrustedURL($ctx['origin'].'/sso/autorizar', ['request' => $request]);
    }
}

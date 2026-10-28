<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati\Auth\Process;

use SimpleSAML\Auth\{ProcessingFilter,State};
use SimpleSAML\Module\quati\Flow;

final class OidcPolicy extends ProcessingFilter
{
    public function process(array &$state): void
    {
        $ctx = require dirname(__DIR__, 3).'/bootstrap.php';
        $p = $state['Oidc']['AuthorizationRequestParameters'] ?? [];
        if (($p['response_type'] ?? '') !== 'code' || ($p['code_challenge_method'] ?? '') !== 'S256') {
            throw new \RuntimeException('Quati exige Authorization Code com PKCE S256.');
        }
        $scopes = preg_split('/\s+/', trim((string)($p['scope'] ?? '')));
        if (!in_array('openid', $scopes, true) || array_diff($scopes, array_merge(['openid','email','profile'], \App\Service\OidcPersonalData::SCOPES, \App\Service\OidcContinuityPolicy::scopes()))) {
            throw new \RuntimeException('Escopo não permitido.');
        }
        parse_str((string)parse_url($state[State::RESTART] ?? '', PHP_URL_QUERY), $parameters);
        $client = Flow::describe($parameters, $ctx);
        $automatic = $ctx['trusted']->automatic($client);
        $bindings = new \App\Service\OidcSessionBindings($ctx['db']);
        $key = $client['request_key'];
        if ((($state['Attributes']['quatiConsentMode'][0] ?? '') === 'automatic' && !$automatic) || ($state['Attributes']['quatiAuthorizationKey'][0] ?? null) !== $key || !$bindings->claimContinuation($key, $state['Attributes'] ?? [], 'source')) {
            // Cached OP authentication never substitutes the current product's consent policy.
            Flow::start($state, $parameters, 'processing', $ctx);
        }
        if (!(new \App\Service\OidcSessionGuard($ctx['db']))->valid($state['Attributes'] ?? [])) {
            throw new \RuntimeException('A sessão Quati expirou ou foi revogada.');
        }
    }
}

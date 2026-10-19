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
        $id = State::saveState($state, 'quati:portal');
        $browser = bin2hex(random_bytes(32));
        $request = $ctx['bridge']->begin($id, $browser);
        setcookie('__Host-quati_bridge', $browser, ['expires' => time() + 600,'path' => '/','secure' => true,'httponly' => true,'samesite' => 'Lax']);
        (new HTTP())->redirectTrustedURL($ctx['origin'].'/sso/autorizar', ['request' => $request]);
    }
}

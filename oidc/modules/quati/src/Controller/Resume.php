<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati\Controller;

use SimpleSAML\Auth\{Source,State};
use Symfony\Component\HttpFoundation\{Request,Response};

final class Resume
{
    public function __invoke(Request $request): Response
    {
        $ctx = require dirname(__DIR__, 2).'/bootstrap.php';
        if (!$request->isMethod('POST') || !($request->headers->get('Origin') === $ctx['origin'] || ($request->headers->get('Origin') === 'null' && $request->headers->get('Sec-Fetch-Site') === 'same-origin')) || $request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            return new Response('Transação inválida.', 403);
        }
        try {
            $result = $ctx['bridge']->complete((string)$request->request->get('request', ''), (string)$request->request->get('ticket', ''), (string)$request->cookies->get('__Host-quati_bridge', ''));
            $state = State::loadState($result['state'], 'quati:portal');
            $state['Attributes'] = $result['attributes'];
            $state['AuthnInstant'] = $result['authnInstant'];
            setcookie('__Host-quati_bridge', '', ['expires' => time() - 3600,'path' => '/','secure' => true,'httponly' => true,'samesite' => 'Lax']);
            Source::completeAuth($state);
        } catch (\Throwable) {
            return new Response('Transação inválida ou expirada. Reinicie pelo produto.', 400, ['Cache-Control' => 'no-store','Referrer-Policy' => 'no-referrer']);
        }
        throw new \LogicException('SimpleSAMLphp deveria ter redirecionado.');
    }
}

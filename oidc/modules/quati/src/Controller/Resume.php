<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati\Controller;

use SimpleSAML\Auth\{Source,State,ProcessingChain};
use SimpleSAML\Session;
use SimpleSAML\Module\quati\Auth\Source\Portal;
use Symfony\Component\HttpFoundation\{Request,Response};

final class Resume
{
    public function __invoke(Request $request): Response
    {
        $ctx = require dirname(__DIR__, 2).'/bootstrap.php';
        $flow = (string)$request->request->get('request', '');
        $stage = 'origin';
        $flags = ['bridge_cookie_present' => $request->cookies->has('__Host-quati_bridge'), 'op_php_cookie_present' => $request->cookies->has('__Host-quati_op_php'), 'op_cookie_present' => $request->cookies->has('__Host-quati_op')];
        if (!$request->isMethod('POST') || !($request->headers->get('Origin') === $ctx['origin'] || ($request->headers->get('Origin') === 'null' && $request->headers->get('Sec-Fetch-Site') === 'same-origin')) || $request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            $ctx['diagnostics']->record($flow, $stage, 'rejected', null, $flags);
            return new Response('Transação inválida.', 403, ['Cache-Control' => 'no-store']);
        }
        try {
            $stage = 'ticket_validation';
            $result = $ctx['bridge']->complete($flow, (string)$request->request->get('ticket', ''), (string)$request->cookies->get('__Host-quati_bridge', ''), function (string $id, string $consentMode = 'explicit') use (&$stage, &$flags, $ctx) {
                $stage = 'state_load';
                // Legacy IDs may include a restart URL. Never redirect while validating a handoff.
                $raw = State::parseStateID($id)['id'];
                State::validateStateId($raw);
                $state = State::loadState($raw, 'quati:portal', true);
                $flags['state_present'] = $state !== null;
                if ($state === null) {
                    throw new \SimpleSAML\Error\NoState();
                }
                $stage = 'state_validation';
                if (($state['quati:source'] ?? null) !== 'quati-portal') {
                    throw new \UnexpectedValueException('Invalid native authentication state.');
                }
                if (($state['quati:mode'] ?? 'source') === 'processing') {
                    if (($state['ReturnURL'] ?? null) !== \SimpleSAML\Module::getModuleURL('oidc/authorization') || isset($state['ReturnCall']) || !isset($state[ProcessingChain::FILTERS_INDEX])) {
                        throw new \UnexpectedValueException('Invalid native processing state.');
                    }
                } elseif (($state['quati:mode'] ?? 'source') !== 'source' || ($state['\\SimpleSAML\\Auth\\Source.id'] ?? null) !== 'quati-portal' || ($state['LoginCompletedHandler'] ?? null) !== [Portal::class, 'loginCompleted']) {
                    throw new \UnexpectedValueException('Invalid native authentication state.');
                }
                $original = ($state['quati:mode'] ?? 'source') === 'processing' ? ($state[State::RESTART] ?? '') : ($state['\\SimpleSAML\\Auth\\Source.Return'] ?? '');
                parse_str((string)parse_url($original, PHP_URL_QUERY), $parameters);
                $client = \SimpleSAML\Module\quati\Flow::describe($parameters, $ctx);
                $automatic = $ctx['trusted']->automatic($client);
                if (($state['quati:request_key'] ?? '') !== $client['request_key'] || ($consentMode === 'automatic' && !$automatic)) {
                    throw new \UnexpectedValueException('Authorization policy changed.');
                }
                return $state;
            });
            $state = $result['restoredState'];
            $state['Attributes'] = $result['attributes'];
            $state['Attributes']['quatiConsentMode'] = [$result['consentMode']];
            $state['AuthnInstant'] = $result['authnInstant'];
            $ctx['diagnostics']->record($flow, 'ticket_committed', 'success', null, $flags);
            // completeAuth deletes native state and may terminate PHP via a redirect: no DB transaction can span it.
            // Once committed, even a downstream failure must never make the ticket reusable.
            setcookie('__Host-quati_bridge', '', ['expires' => time() - 3600,'path' => '/','secure' => true,'httponly' => true,'samesite' => 'Lax']);
            $stage = 'auth_complete';
            $ctx['diagnostics']->record($flow, $stage, 'started', null, $flags);
            if (($state['quati:mode'] ?? 'source') === 'processing') {
                // Refresh cached source attributes to the currently authenticated portal account.
                Session::getSessionFromRequest()->doLogin('quati-portal', ['Attributes' => $state['Attributes'], 'AuthnInstant' => $state['AuthnInstant']]);
                (new \App\Service\OidcSessionBindings($ctx['db']))->bindContinuation($state[State::ID], $state['Attributes'], 'native');
                ProcessingChain::resumeProcessing($state);
            } else {
                $key = $result['authorizationKey'];
                if (is_string($key) && preg_match('/^[a-f0-9]{64}$/D', $key)) {
                    $state['Attributes']['quatiAuthorizationKey'] = [$key];
                    (new \App\Service\OidcSessionBindings($ctx['db']))->bindContinuation($key, $state['Attributes'], 'source');
                }
                Source::completeAuth($state);
            }
            throw new \LogicException('Native authentication unexpectedly returned.');
        } catch (\Throwable $e) {
            $flags['headers_sent'] = headers_sent();
            $reference = $ctx['diagnostics']->record($flow, $stage, 'failed', $e, $flags);
            return new Response('Não foi possível concluir o acesso. Reinicie pelo produto. Referência: '.$reference, 400, ['Cache-Control' => 'no-store','Referrer-Policy' => 'no-referrer']);
        }
    }
}

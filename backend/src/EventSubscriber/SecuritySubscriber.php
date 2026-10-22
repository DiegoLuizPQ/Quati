<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Security\User;
use App\Service\{SessionService,OidcBridge};
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\{RequestEvent,ResponseEvent};
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class SecuritySubscriber implements EventSubscriberInterface
{
    public function __construct(private Security $security, private SessionService $sessions, private string $origin, private TokenStorageInterface $tokens, private OidcBridge $bridge)
    {
    }
    public static function getSubscribedEvents(): array
    {
        return ['kernel.request' => [['origin',20],['session',-10]],'kernel.response' => ['headers',-100],LogoutEvent::class => 'logout'];
    }
    public function origin(RequestEvent $e): void
    {
        if (!$e->isMainRequest()) {
            return;
        }$r = $e->getRequest();
        if (!$r->isSecure()) {
            if (!$r->isMethodSafe()) {
                throw new \Symfony\Component\HttpKernel\Exception\HttpException(400, 'HTTPS obrigatório.');
            }
            $e->setResponse(new RedirectResponse(rtrim($this->origin, '/').$r->getRequestUri(), 301));
            return;
        }
        if (!$r->isMethodSafe()) {
            if ($r->headers->get('Sec-Fetch-Site') === 'cross-site') {
                throw new AccessDeniedHttpException('Origem não permitida.');
            }
            $o = $r->headers->get('Origin');
            if ($o !== null && !($o === 'null' && $r->headers->get('Sec-Fetch-Site') === 'same-origin') && !hash_equals(rtrim($this->origin, '/'), $o)) {
                throw new AccessDeniedHttpException('Origem não permitida.');
            }
        }
        if ($r->getPathInfo() === '/sair' && !$r->isMethod('POST')) {
            throw new AccessDeniedHttpException('Use o botão de sair.');
        }
    }
    public function session(RequestEvent $e): void
    {
        if (!$e->isMainRequest()) {
            return;
        }$u = $this->security->getUser();
        if ($u instanceof User && !$this->sessions->valid($e->getRequest(), $u)) {
            // Otherwise the firewall writes the old authentication back into the new session.
            $r = $e->getRequest();
            $pending = null;
            $passive = false;
            if ($r->isMethod('GET') && $r->getPathInfo() === '/sso/autorizar') {
                $candidate = (string)$r->query->get('request', '');
                try {
                    if ($this->bridge->pending($candidate, (string)$r->cookies->get('__Host-quati_bridge', ''))) {
                        $pending = $candidate;
                        $display = $this->bridge->client($candidate, (string)$r->cookies->get('__Host-quati_bridge', ''));
                        $passive = ($display['prompt'] ?? '') === 'none';
                    }
                } catch (\RuntimeException) {
                }
            }
            $this->tokens->setToken(null);
            $r->getSession()->invalidate();
            if ($pending !== null) {
                $r->getSession()->set('sso_request', $pending);
            }
            $e->setResponse(new RedirectResponse($passive && $pending !== null ? '/sso/autorizar?request='.$pending : '/entrar'));
            return;
        }
        if ($u instanceof User && !$u->hasCpf && !in_array($e->getRequest()->getPathInfo(), ['/conta/cpf', '/sair'], true)) {
            $e->setResponse(new RedirectResponse('/conta/cpf'));
        }
    }
    public function logout(LogoutEvent $e): void
    {
        $this->sessions->end($e->getRequest());
    }
    public function headers(ResponseEvent $e): void
    {
        $h = $e->getResponse()->headers;
        $formOrigin = $e->getRequest()->attributes->get('_quati_oidc_form_origin');
        $formAction = "'self'";
        if ($e->getRequest()->getPathInfo() === '/sso/autorizar' && $e->getRequest()->isMethod('POST') && is_string($formOrigin) && preg_match('~^https://(?:[a-zA-Z0-9.-]+|\[[0-9a-fA-F:]+\])(?::[0-9]{1,5})?$~D', $formOrigin)) {
            $formAction .= ' '.$formOrigin;
        }
        $h->set('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'self'; form-action {$formAction}; base-uri 'none'; frame-ancestors 'none'; object-src 'none'");
        $h->set('Strict-Transport-Security', 'max-age=31536000');
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'DENY');
        $h->set('Referrer-Policy', 'no-referrer');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $h->set('Cache-Control', 'no-store, private');
        $h->set('X-Quati-Version', \App\Release::VERSION);
        $h->set('X-Request-ID', bin2hex(random_bytes(12)));
        $h->remove('X-Powered-By');
    }
}

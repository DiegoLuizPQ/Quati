<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\{OidcBridge,TrustedOidcClients};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\HttpKernel\Exception\{HttpException,BadRequestHttpException};

final class SsoController extends AbstractController
{
    public function __construct(private OidcBridge $bridge, private TrustedOidcClients $trusted)
    {
    }
    // Apenas um sinal para iniciar OIDC. Nunca concede acesso ou devolve perfil.
    #[Route('/sso/presenca', methods:['GET'])]
    public function presence(Request $request): Response
    {
        $portal = 'https://goootech.net';
        if ($request->headers->get('Origin') !== $portal || !$request->isMethod('GET')
            || $request->query->count() || $request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            return new Response('', 403, ['Vary' => 'Origin']);
        }
        return new Response($this->getUser() ? '1' : '0', 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Access-Control-Allow-Origin' => $portal,
            'Access-Control-Allow-Credentials' => 'true',
            'Vary' => 'Origin, Cookie',
            'Cross-Origin-Resource-Policy' => 'same-site',
        ]);
    }

    #[Route('/sso/autorizar', methods:['GET','POST'])] public function authorize(Request $r): Response
    {
        $request = (string)($r->request->get('request') ?? $r->query->get('request', ''));
        $browser = (string)$r->cookies->get('__Host-quati_bridge', '');
        try {
            $pending = $this->bridge->pending($request, $browser);
        } catch (\RuntimeException) {
            throw new HttpException(503, 'A integração com produtos está em homologação.');
        }
        if (!$pending) {
            throw new BadRequestHttpException('Transação inválida ou expirada. Inicie novamente pelo produto.');
        }
        $client = $this->bridge->client($request, $browser);
        if ($client === null && !$this->getUser()) {
            $r->getSession()->set('sso_request', $request);
            return $this->redirect('/entrar');
        }
        if ($client === null) {
            throw new BadRequestHttpException('Inicie novamente o acesso pelo produto.');
        }
        try {
            $automatic = $this->trusted->automatic($client);
        } catch (\InvalidArgumentException) {
            throw new BadRequestHttpException('Produto ou permissões não autorizados.');
        }
        if (($client['prompt'] ?? '') === 'none' && (!$automatic || !$this->getUser())) {
            $error = $this->getUser() ? 'consent_required' : 'login_required';
            $separator = parse_url($client['callback'], PHP_URL_QUERY) === null ? '?' : '&';
            return $this->redirect($client['callback'].$separator.http_build_query(['error' => $error, 'state' => $client['rp_state'] ?? ''], '', '&', PHP_QUERY_RFC3986));
        }
        if (!$this->getUser()) {
            $r->getSession()->set('sso_request', $request);
            return $this->redirect('/entrar');
        }
        if ($r->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('sso', $r->request->get('_csrf_token'))) {
                throw new HttpException(403, 'Atualize a página e tente novamente.');
            }
            $autoPost = $r->request->get('_automatic') === '1';
            if ($autoPost && !$automatic) {
                throw new BadRequestHttpException('Autorização alterada. Inicie novamente pelo produto.');
            }
            $ticket = $this->bridge->approve($request, $browser, $this->getUser()->getUserIdentifier(), (string)$r->getSession()->get('quati_verifier', ''), $autoPost ? 'automatic' : 'explicit');
            $r->attributes->set('_quati_oidc_form_origin', $client['origin']);
            return $this->render('sso/resume.html.twig', ['request' => $request,'ticket' => $ticket, 'approval' => false]);
        }
        if ($automatic) {
            return $this->render('sso/resume.html.twig', ['request' => $request, 'ticket' => null, 'approval' => true]);
        }
        return $this->render('sso/authorize.html.twig', ['request' => $request, 'client' => $client]);
    }
}

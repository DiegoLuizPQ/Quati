<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\OidcBridge;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\HttpKernel\Exception\{HttpException,BadRequestHttpException};

final class SsoController extends AbstractController
{
    public function __construct(private OidcBridge $bridge)
    {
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
        if (!$this->getUser()) {
            $r->getSession()->set('sso_request', $request);
            return $this->redirect('/entrar');
        }
        $client = $this->bridge->client($request, $browser);
        if ($client === null) {
            throw new BadRequestHttpException('Inicie novamente o acesso pelo produto.');
        }
        if ($r->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('sso', $r->request->get('_csrf_token'))) {
                throw new HttpException(403, 'Atualize a página e tente novamente.');
            }
            $ticket = $this->bridge->approve($request, $browser, $this->getUser()->getUserIdentifier(), (string)$r->getSession()->get('quati_verifier', ''));
            $r->attributes->set('_quati_oidc_form_origin', $client['origin']);
            return $this->render('sso/resume.html.twig', ['request' => $request,'ticket' => $ticket]);
        }
        return $this->render('sso/authorize.html.twig', ['request' => $request, 'client' => $client]);
    }
}

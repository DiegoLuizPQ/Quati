<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\{AccountService,AbuseLimiter};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\{Request,Response};

final class AuthController extends AbstractController
{
    public function __construct(private AccountService $accounts, private AbuseLimiter $limiter)
    {
    }
    #[Route('/', methods:['GET'])] public function home(): Response
    {
        return $this->redirect('/conta');
    }
    #[Route('/entrar', name:'login', methods:['GET','POST'])] public function login(): Response
    {
        if ($this->getUser()) {
            return $this->redirect('/conta');
        }return $this->render('auth/login.html.twig');
    }
    #[Route('/cadastro', methods:['GET','POST'])] public function register(Request $r): Response
    {
        if ($r->isMethod('POST')) {
            $this->csrf($r, 'register');
            $this->limiter->check('register', $r->getClientIp() ?? 'unknown', (string)$r->request->get('email', ''), 5);
            try {
                $this->accounts->register((string)$r->request->get('email', ''), (string)$r->request->get('password', ''), (string)$r->request->get('name', ''));
                $this->addFlash('success', 'Se o cadastro puder ser concluído, você receberá um e-mail com os próximos passos.');
                return $this->redirect('/entrar');
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }return $this->render('auth/register.html.twig');
    }
    #[Route('/recuperar', methods:['GET','POST'])] public function recover(Request $r): Response
    {
        return $this->requestToken($r, 'reset');
    }
    #[Route('/reenviar-confirmacao', methods:['GET','POST'])] public function resend(Request $r): Response
    {
        return $this->requestToken($r, 'verify');
    }
    private function requestToken(Request $r, string $purpose): Response
    {
        if ($r->isMethod('POST')) {
            $this->csrf($r, 'request');
            $email = (string)$r->request->get('email', '');
            $this->limiter->check('recovery', $r->getClientIp() ?? 'unknown', $email, 5);
            try {
                $this->accounts->requestToken($email, $purpose);
            } catch (\InvalidArgumentException) {
            }$this->addFlash('success', 'Se houver uma conta elegível, enviaremos as instruções ao e-mail informado.');
            return $this->redirect('/entrar');
        }
        return $this->render('auth/request.html.twig', ['purpose' => $purpose]);
    }
    #[Route('/confirmar', methods:['GET','POST'])] public function verify(Request $r): Response
    {
        return $this->consume($r, 'verify');
    }
    #[Route('/redefinir', methods:['GET','POST'])] public function reset(Request $r): Response
    {
        return $this->consume($r, 'reset');
    }
    #[Route('/confirmar-email', methods:['GET','POST'])] public function confirmEmail(Request $r): Response
    {
        return $this->consume($r, 'email');
    }
    private function consume(Request $r, string $purpose): Response
    {
        if ($r->isMethod('POST')) {
            $this->csrf($r, 'token');
            $this->limiter->check('token', $r->getClientIp() ?? 'unknown', '', 20);
            try {
                $ok = $this->accounts->consumeToken((string)$r->request->get('token', ''), $purpose, $r->request->get('password'));
                $this->addFlash($ok ? 'success' : 'error', $ok ? 'Tudo certo. Entre com os dados da sua conta.' : 'Este link é inválido, expirou ou já foi utilizado.');
                if ($ok) {
                    $sso = $purpose === 'verify' ? $r->getSession()->get('sso_request') : null;
                    $r->getSession()->invalidate();
                    if (is_string($sso) && preg_match('/^[a-f0-9]{64}$/', $sso)) {
                        $r->getSession()->set('sso_request', $sso);
                    }
                    $r->getSession()->getFlashBag()->add('success', 'Tudo certo. Entre com os dados da sua conta.');
                    return $this->redirect('/entrar');
                }
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }
        return $this->render('auth/token.html.twig', ['purpose' => $purpose]);
    }
    #[Route('/sair', methods:['GET','POST'])] public function logout(): Response
    {
        throw new \LogicException('Logout deve ser interceptado pelo firewall.');
    }
    #[Route('/privacidade', methods:['GET'])] public function privacy(): Response
    {
        return $this->render('privacy.html.twig');
    }
    #[Route('/saude', methods:['GET'])] public function health(): Response
    {
        return $this->json(['service' => 'quati','status' => 'ok','version' => '0.1.0']);
    }
    private function csrf(Request $r, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $r->request->get('_csrf_token'))) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(403, 'Atualize a página e tente novamente.');
        }
    }
}

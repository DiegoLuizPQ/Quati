<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\{LoginAuthenticator, UserProvider};
use App\Service\{AccountService, AbuseLimiter, SessionService};
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\{Request,Response};

final class AuthController extends AbstractController
{
    public function __construct(private AccountService $accounts, private AbuseLimiter $limiter, private \App\Service\GoogleOidc $google)
    {
    }
    #[Route('/', methods:['GET'])] public function home(): Response
    {
        return $this->redirect('/conta');
    }
    #[Route('/entrar', name:'login', methods:['GET','POST'])] public function login(Request $r, SessionService $sessions, UserProvider $users, Security $security): Response
    {
        if ($this->getUser()) {
            return $this->redirect('/conta');
        }
        $session = $r->getSession();
        if ($r->query->get('trocar') === '1') {
            $session->remove('login_email');
            $session->remove('google_flow');
            $session->remove('google_pending');
            $session->remove('login_mfa');
        }
        if ($r->isMethod('POST')) {
            $this->csrf($r, 'login');
            try {
                $session->set('login_email', $this->accounts->email((string)$r->request->get('email', '')));
                $session->remove('login_mfa');
                return $this->redirect('/entrar');
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }
        $challenge = $session->get('login_mfa');
        if (is_array($challenge) && ($challenge['at'] ?? 0) < time() - 300) {
            $session->remove('login_mfa');
            $challenge = null;
            $this->addFlash('error', 'O tempo para confirmar terminou. Digite sua senha novamente.');
        }
        // Only a verified callback for an already linked account sets this server-side challenge.
        // Registration and linking go through google_pending and never enter this branch.
        if ($r->isMethod('GET') && ($challenge['google'] ?? false) === true
            && $this->google->available() && $sessions->trusted($r, $challenge['id'])) {
            try {
                $user = $users->loadUserByIdentifier($challenge['id']);
            } catch (UserNotFoundException) {
                $user = null;
            }
            if (!$user || !$user->verified || !$user->mfa || $user->id !== $challenge['id']
                || $user->version !== $challenge['version']) {
                $session->remove('login_mfa');
                $session->remove('login_email');
                $this->addFlash('error', 'O acesso mudou. Entre novamente.');
                return $this->redirect('/entrar');
            }
            // Same Symfony session, CPF checks and pending SSO destination as a password login.
            return $security->login($user, LoginAuthenticator::class, 'main') ?? $this->redirect('/conta');
        }
        return $this->render('auth/login.html.twig', ['email' => $session->get('login_email', ''), 'mfa' => is_array($challenge), 'google' => $this->google->available()]);
    }
    #[Route('/cadastro', methods:['GET','POST'])] public function register(Request $r): Response
    {
        if ($this->getUser()) {
            return $this->redirect('/conta');
        }
        $session = $r->getSession();
        $data = $session->get('registration', []);
        if (($data['at'] ?? 0) < time() - 1800) {
            $data = [];
            $session->remove('registration');
        }
        $step = isset($data['cpf'], $data['email']) ? 'password' : (isset($data['email']) ? 'cpf' : (isset($data['name']) ? 'email' : 'name'));
        // Back links only expose steps whose prerequisites have already been completed.
        $back = $r->query->get('etapa');
        if ($back === 'nome' || ($back === 'email' && isset($data['name'])) || ($back === 'cpf' && isset($data['email']))) {
            $step = ['nome' => 'name', 'email' => 'email', 'cpf' => 'cpf'][$back];
        }
        if ($r->isMethod('POST')) {
            $this->csrf($r, 'register');
            try {
                $submitted = (string)$r->request->get('_step', '');
                if ($submitted === 'name') {
                    $step = 'name';
                    $name = trim((string)$r->request->get('name', ''));
                    if (mb_strlen($name) > 80) {
                        throw new \InvalidArgumentException('Use até 80 caracteres no nome.');
                    }
                    $session->set('registration', ['name' => $name, 'at' => time()]);
                    return $this->redirect('/cadastro');
                }
                if ($submitted === 'email' && isset($data['name'])) {
                    $step = 'email';
                    $data['email'] = $this->accounts->email((string)$r->request->get('email', ''));
                    $session->set('registration', $data);
                    return $this->redirect('/cadastro');
                }
                if ($submitted === 'cpf' && isset($data['email'], $data['name'])) {
                    $step = 'cpf';
                    $data['cpf'] = \App\Service\Cpf::normalize((string)$r->request->get('cpf', ''));
                    $session->set('registration', $data);
                    return $this->redirect('/cadastro');
                }
                if ($submitted !== 'password' || !isset($data['email'], $data['name'], $data['cpf'])) {
                    return $this->redirect('/cadastro');
                }
                $password = (string)$r->request->get('password', '');
                if ($password !== (string)$r->request->get('password_confirmation', '')) {
                    throw new \InvalidArgumentException('As senhas precisam ser iguais.');
                }
                $this->limiter->check('register', $r->getClientIp() ?? 'unknown', $data['email'], 5);
                $this->accounts->register($data['email'], $password, $data['name'], $data['cpf']);
                $session->remove('registration');
                $session->set('registration_sent', true);
                return $this->redirect('/cadastro/confirmacao');
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }
        return $this->render('auth/register.html.twig', ['step' => $step, 'data' => $data, 'google' => $this->google->available()]);
    }
    #[Route('/cadastro/confirmacao', methods:['GET'])] public function registrationSent(Request $r): Response
    {
        if (!$r->getSession()->get('registration_sent')) {
            return $this->redirect('/cadastro');
        }
        return $this->render('auth/confirmation.html.twig');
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
    #[Route('/concluir-cadastro', methods:['GET','POST'])] public function completeRegistration(Request $r): Response
    {
        return $this->consume($r, 'activate');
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
                if ($purpose === 'activate' && $r->request->get('password') !== $r->request->get('password_confirmation')) {
                    throw new \InvalidArgumentException('As senhas precisam ser iguais.');
                }
                $ok = $this->accounts->consumeToken((string)$r->request->get('token', ''), $purpose, $r->request->get('password'));
                $this->addFlash($ok ? 'success' : 'error', $ok ? 'Tudo certo. Entre com os dados da sua conta.' : 'Este link é inválido, expirou ou já foi utilizado.');
                if ($ok) {
                    $sso = in_array($purpose, ['verify', 'activate'], true) ? $r->getSession()->get('sso_request') : null;
                    $r->getSession()->invalidate();
                    if (is_string($sso) && preg_match('/^[a-f0-9]{64}$/', $sso)) {
                        $r->getSession()->set('sso_request', $sso);
                    }
                    if (in_array($purpose, ['verify', 'activate'], true)) {
                        $r->getSession()->set('registration_security', true);
                    }
                    $r->getSession()->getFlashBag()->add('success', $purpose === 'activate' ? 'E-mail confirmado e nova senha salva. Entre para continuar.' : 'Tudo certo. Entre com os dados da sua conta.');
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
        return $this->json(['service' => 'quati','status' => 'ok','version' => \App\Release::VERSION]);
    }
    private function csrf(Request $r, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $r->request->get('_csrf_token'))) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(403, 'Atualize a página e tente novamente.');
        }
    }
}

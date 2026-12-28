<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\{AbuseLimiter, GoogleAccounts, GoogleOidc, MfaService, SecurityEvents};
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class GoogleController extends AbstractController
{
    public function __construct(private GoogleOidc $google, private GoogleAccounts $accounts,
        private AbuseLimiter $limiter, private MfaService $mfa, private SecurityEvents $events) {}

    #[Route('/google/iniciar', methods: ['GET'])]
    public function start(Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirect('/conta');
        }
        if (!$this->google->available() || !in_array($request->headers->get('Sec-Fetch-Site'), [null, 'same-origin', 'none'], true)) {
            return $this->redirect('/entrar');
        }
        if ($request->headers->has('Sec-Purpose') || $request->headers->get('Purpose') === 'prefetch') {
            return new Response('', 204);
        }
        $this->limiter->check('google-start', $request->getClientIp() ?? 'unknown', '', 25);
        return $this->redirect($this->google->start($request->getSession()));
    }

    #[Route('/google/retorno', methods: ['GET'])]
    public function callback(Request $request): Response
    {
        $session = $request->getSession();
        if ($this->getUser()) {
            $session->remove('google_flow');
            return $this->redirect('/conta');
        }
        try {
            $identity = $this->google->finish($session, $request->query->all());
            $flow = $this->accounts->resolve($identity);
        } catch (\DomainException) {
            $this->addFlash('error', 'Entre com a senha do Quati e confira o autenticador em Segurança. Para vincular, use uma conta Google com o mesmo e-mail do Quati.');
            return $this->redirect('/entrar');
        } catch (\Throwable) {
            $this->events->record('google.callback_failed');
            $this->addFlash('error', 'Não foi possível concluir o acesso com Google. Tente novamente ou use seu e-mail.');
            return $this->redirect('/entrar');
        }
        $session->migrate(true);
        $session->remove('login_mfa');
        $session->remove('login_email');
        if ($flow['mode'] === 'login') {
            // Reuse Symfony's existing second-factor challenge and SSO return path.
            $session->set('login_email', $flow['email']);
            $session->set('login_mfa', ['id' => $flow['id'], 'version' => $flow['version'], 'at' => time(), 'google' => true]);
            return $this->redirect('/entrar');
        }
        $session->set('google_pending', $flow + ['form' => bin2hex(random_bytes(16))]);
        return $this->redirect('/google/confirmar');
    }

    #[Route('/google/confirmar', methods: ['GET', 'POST'])]
    public function confirm(Request $request): Response
    {
        $session = $request->getSession();
        $flow = $session->get('google_pending');
        if ($this->getUser() || !$this->google->available() || !$flow || $flow['expires'] <= time()) {
            $session->remove('google_pending');
            return $this->redirect('/entrar');
        }
        $new = $flow['mode'] === 'new';
        $askCpf = $new && !isset($flow['cpf_cipher']);
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('google-'.$flow['form'], $request->request->get('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            $this->limiter->check('google-confirm', $request->getClientIp() ?? 'unknown', $flow['email'], 5);
            try {
                if ($askCpf) {
                    $flow = $this->accounts->withCpf($flow, (string)$request->request->get('cpf', ''));
                    $flow['form'] = bin2hex(random_bytes(16));
                    $session->set('google_pending', $flow);
                    return $this->redirect('/google/confirmar');
                }
                if ($new) {
                    $codes = $this->accounts->register($flow, $request->request->all());
                    $session->remove('google_pending');
                    $session->migrate(true);
                    return $this->render('auth/codes.html.twig', ['codes' => $codes]);
                }
                $this->accounts->link($flow, (string)$request->request->get('password'), (string)$request->request->get('otp'));
                $session->remove('google_pending');
                $session->migrate(true);
                $this->addFlash('success', 'Google vinculado. Entre novamente e use um novo código do autenticador.');
                return $this->redirect('/entrar');
            } catch (UniqueConstraintViolationException|\DomainException) {
                $this->events->record('google.confirm_failed');
                $this->addFlash('error', 'Não foi possível confirmar. Confira os dados ou use o acesso por e-mail.');
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
            return $this->redirect('/google/confirmar');
        }
        return $this->render('auth/google.html.twig', [
            'new' => $new, 'askCpf' => $askCpf, 'email' => $flow['email'], 'form' => $flow['form'], 'secret' => $flow['secret'] ?? '',
            'provisioning' => $new && !$askCpf ? $this->mfa->provisioning($flow['secret'], $flow['email']) : '',
        ]);
    }
}

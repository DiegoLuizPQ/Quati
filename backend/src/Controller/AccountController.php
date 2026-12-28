<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\User;
use App\Service\{AccountService,SessionService,MfaService,Crypto,AbuseLimiter,AvatarService};
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\{Request,Response};

#[Route('/conta')]
final class AccountController extends AbstractController
{
    public function __construct(private Connection $db, private AccountService $accounts, private SessionService $sessions, private MfaService $mfa, private Crypto $crypto, private AbuseLimiter $limiter, private AvatarService $avatars, private \App\Service\GoogleAccounts $google)
    {
    }
    private function user(): User
    {
        $u = $this->getUser();
        if (!$u instanceof User) {
            throw $this->createAccessDeniedException();
        }return $u;
    }
    #[Route('/cpf', methods:['GET','POST'])] public function completeCpf(Request $r): Response
    {
        $u = $this->user();
        if ($u->hasCpf) {
            return $this->redirect('/conta');
        }
        if ($r->isMethod('POST')) {
            $this->csrf($r);
            $this->limiter->check('cpf', $r->getClientIp() ?? 'unknown', $u->id, 5);
            try {
                $this->accounts->completeCpf($u->id, (string)$r->request->get('cpf', ''));
                if ($r->getSession()->get('registration_security') && !$u->mfa) {
                    return $this->redirect('/conta/boas-vindas');
                }
                $r->getSession()->remove('registration_security');
                $next = $r->getSession()->remove('sso_request');
                return $this->redirect(is_string($next) && preg_match('/^[a-f0-9]{64}$/', $next) ? '/sso/autorizar?request='.$next : '/conta');
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }
        return $this->render('auth/cpf.html.twig');
    }
    #[Route('', methods:['GET'])] public function overview(Request $r): Response
    {
        $u = $this->user();
        $section = (string)$r->query->get('secao', 'inicio');
        if (!in_array($section, ['inicio', 'perfil', 'seguranca', 'dispositivos', 'atividade', 'privacidade'], true)) {
            return $this->redirect('/conta');
        }
        return $this->accountView($r, $section);
    }
    #[Route('/perfil/{field}', requirements: ['field' => 'nome|email'], methods: ['GET'])] public function editProfile(Request $r, string $field): Response
    {
        return $this->accountView($r, 'perfil', $field);
    }
    private function accountView(Request $r, string $section, ?string $editField = null): Response
    {
        $u = $this->user();
        $events = $section === 'atividade' ? $this->db->fetchAllAssociative('SELECT action, result, created_at FROM audit_events WHERE user_id = ? ORDER BY created_at DESC LIMIT 15', [$u->id]) : [];
        return $this->render('account.html.twig', ['googleLinked' => $section === 'seguranca' && $this->google->linked($u->id), 'maskedCpf' => $this->accounts->maskedCpf($u->id), 'hasAvatar' => $this->avatars->exists($u->id), 'section' => $section, 'editField' => $editField, 'pendingEmailChange' => $this->accounts->pendingEmailChange($u->id), 'sessions' => $this->sessions->listing('auth_sessions', $u->id),'devices' => $this->sessions->listing('trusted_devices', $u->id),'events' => $events,'currentSession' => $r->getSession()->get('quati_session_id'),'pendingSecret' => $r->getSession()->get('pending_totp')]);
    }
    #[Route('/boas-vindas', methods:['GET','POST'])] public function onboarding(Request $r): Response
    {
        $u = $this->user();
        if (!$r->getSession()->get('registration_security') || $u->mfa) {
            return $this->redirect('/conta');
        }
        if ($r->isMethod('POST')) {
            $this->csrf($r);
            $choice = $r->request->get('choice');
            if (!in_array($choice, ['enable', 'later'], true)) {
                throw $this->createAccessDeniedException();
            }
            if ($choice === 'enable') {
                if ($r->getSession()->get('registration_security_at', 0) < time() - 600) {
                    $r->getSession()->invalidate();
                    $this->addFlash('error', 'Entre novamente para configurar o autenticador.');
                    return $this->redirect('/entrar');
                }
                // Session was established with the password immediately before this enrollment.
                $seed = $this->mfa->newSecret();
                $r->getSession()->set('pending_totp', $this->crypto->encrypt($seed, 'pending:'.$u->id, true));
                $r->getSession()->set('pending_totp_at', time());
                return $this->redirect('/conta/mfa/configurar');
            }
            $r->getSession()->remove('registration_security');
            $r->getSession()->remove('registration_security_at');
            $r->getSession()->remove('pending_totp');
            $r->getSession()->remove('pending_totp_at');
            $next = $r->getSession()->remove('sso_request');
            return $this->redirect(is_string($next) && preg_match('/^[a-f0-9]{64}$/', $next) ? '/sso/autorizar?request='.$next : '/conta');
        }
        return $this->render('auth/security-choice.html.twig');
    }
    #[Route('/perfil', methods:['POST'])] public function profile(Request $r): Response
    {
        $this->csrf($r);
        $name = trim((string)$r->request->get('name', ''));
        if (mb_strlen($name) > 80) {
            $this->addFlash('error', 'Use até 80 caracteres no nome.');
            return $this->redirect('/conta/perfil/nome');
        }
        $u = $this->user();
        $this->db->update('users', ['name_cipher' => $this->crypto->encrypt($name, 'name:'.$u->id)], ['id' => $u->id]);
        $this->accounts->audit($u->id, 'profile.updated');
        $this->addFlash('success', 'Nome atualizado.');
        return $this->redirect('/conta?secao=perfil');
    }
    #[Route('/senha', methods:['POST'])] public function password(Request $r): Response
    {
        $this->csrf($r);
        try {
            $this->proof($r);
            $this->accounts->changePassword($this->user()->id, (string)$r->request->get('new_password', ''));
            $r->getSession()->invalidate();
            return $this->redirect('/entrar');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirect('/conta?secao=seguranca');
        }
    }
    #[Route('/email', methods:['POST'])] public function email(Request $r): Response
    {
        $this->csrf($r);
        try {
            $this->proof($r);
            $this->accounts->requestEmailChange($this->user()->id, (string)$r->request->get('new_email', ''));
            $this->addFlash('success', 'Se o endereço estiver disponível, você receberá um link para confirmar a alteração.');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirect('/conta/perfil/email');
        }return $this->redirect('/conta?secao=perfil');
    }
    #[Route('/email/cancelar', methods: ['GET', 'POST'])] public function cancelEmail(Request $r): Response
    {
        $u = $this->user();
        if ($r->isMethod('GET')) {
            return $this->accounts->pendingEmailChange($u->id) ? $this->accountView($r, 'perfil', 'cancelar-email') : $this->redirect('/conta?secao=perfil');
        }
        $this->csrf($r);
        if ($r->request->get('confirm_cancel') !== 'yes') {
            throw $this->createAccessDeniedException();
        }
        $cancelled = $this->accounts->cancelEmailChange($u->id, (string)$r->request->get('request_id', ''));
        $this->addFlash($cancelled ? 'success' : 'error', $cancelled ? 'Troca de e-mail cancelada. Seu e-mail atual foi mantido.' : 'Esta solicitação já foi atualizada. Confira a pendência atual.');
        return $this->redirect('/conta?secao=perfil');
    }
    #[Route('/mfa/preparar', methods:['POST'])] public function prepareMfa(Request $r): Response
    {
        $this->csrf($r);
        try {
            $this->proof($r);
            if ($this->user()->mfa) {
                throw new \InvalidArgumentException('A verificação em duas etapas já está ativa.');
            }$seed = $this->mfa->newSecret();
            $r->getSession()->set('pending_totp', $this->crypto->encrypt($seed, 'pending:'.$this->user()->id, true));
            $r->getSession()->set('pending_totp_at', time());
            return $this->redirect('/conta/mfa/configurar');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirect('/conta?secao=seguranca');
        }
    }
    #[Route('/mfa/configurar', methods:['GET','POST'])] public function setupMfa(Request $r): Response
    {
        $u = $this->user();
        $pending = $r->getSession()->get('pending_totp');
        if (!is_string($pending) || $r->getSession()->get('pending_totp_at', 0) < time() - 600 || $u->mfa) {
            $this->addFlash('error', 'Inicie novamente a configuração do autenticador.');
            return $this->redirect('/conta');
        }
        $seed = $this->crypto->decrypt($pending, 'pending:'.$u->id, true);
        if ($r->isMethod('POST')) {
            $this->csrf($r);
            $this->limiter->check('mfa-enroll', $r->getClientIp() ?? 'unknown', $u->id, 5);
            try {
                $codes = $this->mfa->enroll($u->id, $seed, (string)$r->request->get('otp', ''));
                $next = $r->getSession()->get('sso_request');
                $r->getSession()->invalidate();
                if (is_string($next) && preg_match('/^[a-f0-9]{64}$/', $next)) {
                    $r->getSession()->set('sso_request', $next);
                }
                return $this->render('auth/codes.html.twig', ['codes' => $codes]);
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }
        return $this->render('auth/mfa.html.twig', ['secret' => $seed,'provisioning' => $this->mfa->provisioning($seed, $u->email)]);
    }
    #[Route('/google/remover', methods:['POST'])]
    public function removeGoogle(Request $r): Response
    {
        $this->csrf($r);
        try {
            $this->proof($r);
            $this->google->unlink($this->user()->id, $this->user()->version);
            $r->getSession()->invalidate();
            return $this->redirect('/entrar');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirect('/conta?secao=seguranca');
        }
    }

    #[Route('/mfa/desativar', methods:['POST'])] public function disableMfa(Request $r): Response
    {
        $this->csrf($r);
        try {
            $this->proof($r);
            if (!$this->user()->mfa) {
                throw new \InvalidArgumentException('O autenticador não está ativo.');
            }$this->mfa->disable($this->user()->id);
            $r->getSession()->invalidate();
            return $this->redirect('/entrar');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirect('/conta?secao=seguranca');
        }
    }
    #[Route('/mfa/codigos', methods:['POST'])] public function recoveryCodes(Request $r): Response
    {
        $this->csrf($r);
        try {
            $this->proof($r);
            $u = $this->user();
            if (!$u->mfa) {
                throw new \InvalidArgumentException('Ative primeiro o autenticador.');
            }$codes = $this->db->transactional(function () use ($u) {
                $this->accounts->credentialsChanged($u->id);
                $codes = $this->mfa->regenerate($u->id);
                $this->accounts->audit($u->id, 'mfa.recovery_rotated');
                $this->accounts->notify($this->db->fetchAssociative('SELECT * FROM users WHERE id = ?', [$u->id]), 'Novos códigos de recuperação foram emitidos no Quati.');
                return $codes;
            });
            $r->getSession()->invalidate();
            return $this->render('auth/codes.html.twig', ['codes' => $codes]);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirect('/conta?secao=seguranca');
        }
    }
    #[Route('/sessao/{id}/revogar', methods:['POST'])] public function revokeSession(string $id, Request $r): Response
    {
        return $this->revoke($r, 'auth_sessions', $id);
    }
    #[Route('/dispositivo/{id}/revogar', methods:['POST'])] public function revokeDevice(string $id, Request $r): Response
    {
        return $this->revoke($r, 'trusted_devices', $id);
    }
    private function revoke(Request $r, string $table, string $id): Response
    {
        $this->csrf($r);
        if (!$this->sessions->revoke($table, $id, $this->user()->id)) {
            throw $this->createNotFoundException();
        }$this->addFlash('success', 'Acesso revogado.');
        return $this->redirect('/conta?secao=dispositivos');
    }
    #[Route('/exportar', methods:['POST'])] public function export(Request $r): Response
    {
        $this->csrf($r);
        try {
            $this->proof($r);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirect('/conta?secao=privacidade');
        }$u = $this->user();
        $this->accounts->audit($u->id, 'privacy.export');
        $resp = $this->json(['id' => $u->id,'email' => $u->email,'name' => $u->name,'cpf' => $this->crypto->decrypt((string)$this->db->fetchOne('SELECT cpf_cipher FROM users WHERE id = ?', [$u->id]), 'cpf:'.$u->id),'email_verified' => $u->verified,'mfa_enabled' => $u->mfa,'profile_photo' => ($photo = $this->avatars->read($u->id)) !== null ? ['mime' => 'image/jpeg','base64' => base64_encode($photo)] : null,'sessions' => $this->sessions->listing('auth_sessions', $u->id),'trusted_devices' => $this->sessions->listing('trusted_devices', $u->id),'events' => $this->db->fetchAllAssociative('SELECT action, result, created_at FROM audit_events WHERE user_id = ? ORDER BY created_at DESC', [$u->id])]);
        $resp->headers->set('Content-Disposition', 'attachment; filename="quati-meus-dados.json"');
        return $resp;
    }
    #[Route('/exclusao', methods:['POST'])] public function deletion(Request $r): Response
    {
        $this->csrf($r);
        try {
            $this->proof($r);
            $u = $this->user();
            $this->db->insert('privacy_requests', ['id' => AccountService::id(),'user_id' => $u->id,'kind' => 'deletion','status' => 'pending','created_at' => time()]);
            $this->accounts->audit($u->id, 'privacy.deletion_requested');
            $this->addFlash('success', 'Solicitação registrada. A Goootech analisará vínculos e obrigações antes da exclusão.');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }return $this->redirect('/conta?secao=privacidade');
    }
    #[Route('/autenticar', methods: ['POST'])] public function authenticateAction(Request $r): Response
    {
        $this->csrf($r);
        $action = (string)$r->request->get('_reauth_action', '');
        if (!in_array($action, ['/conta/google/remover', '/conta/email', '/conta/senha', '/conta/mfa/preparar', '/conta/mfa/desativar', '/conta/mfa/codigos', '/conta/exportar', '/conta/exclusao'], true)) {
            return $this->json(['error' => 'Ação não permitida.'], 400);
        }
        $stage = (string)$r->request->get('_reauth_stage', 'complete');
        if (!in_array($stage, ['password', 'otp', 'complete'], true)) {
            return $this->json(['error' => 'Etapa não permitida.'], 400);
        }
        $r->getSession()->remove('account_step_up');
        $u = $this->user();
        try {
            if ($stage === 'otp') {
                $grant = $r->getSession()->get('account_step_up_pending');
                $challenge = (string)$r->request->get('_reauth_challenge', '');
                if (!is_array($grant) || !$u->mfa || !preg_match('/^[a-f0-9]{64}$/', $challenge) || !hash_equals($grant['token'], hash('sha256', $challenge)) || $grant['user'] !== $u->id || $grant['version'] !== $u->version || $grant['expires'] <= time() || $grant['action'] !== $action || !hash_equals($grant['digest'], $this->actionDigest($r))) {
                    $r->getSession()->remove('account_step_up_pending');
                    return $this->json(['error' => 'Confirme sua senha novamente para continuar.', 'restart' => true], 401);
                }
                $this->limiter->check('step-up-mfa', $r->getClientIp() ?? 'unknown', $u->id, 10);
                if (!$this->mfa->verify($u->id, (string)$r->request->get('otp', ''))) {
                    $this->accounts->audit($u->id, 'account.proof_failed', 'failure');
                    return $this->json(['error' => 'Código inválido ou já utilizado. Tente novamente.'], 401);
                }
                $r->getSession()->remove('account_step_up_pending');
            } else {
                $r->getSession()->remove('account_step_up_pending');
                $this->verifyPasswordProof($r, $stage === 'complete');
                if ($stage === 'password' && $u->mfa) {
                    $challenge = bin2hex(random_bytes(32));
                    $r->getSession()->set('account_step_up_pending', ['token' => hash('sha256', $challenge), 'user' => $u->id, 'version' => $u->version, 'action' => $action, 'digest' => $this->actionDigest($r), 'expires' => time() + 180]);
                    return $this->json(['step' => 'otp', 'challenge' => $challenge]);
                }
            }
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $stage === 'password' ? 'Senha incorreta. Tente novamente.' : $e->getMessage()], 401);
        } catch (\Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException $e) {
            return $this->json(['error' => 'Muitas tentativas. Aguarde antes de tentar novamente.'], 429, $e->getHeaders());
        }
        $ticket = bin2hex(random_bytes(32));
        // The native encrypted session retains its exclusive file lock through the request.
        // One short-lived proof, bound to this browser, user, action and exact edited values.
        $r->getSession()->set('account_step_up', ['token' => hash('sha256', $ticket), 'user' => $u->id, 'version' => $u->version, 'action' => $action, 'digest' => $this->actionDigest($r), 'expires' => time() + 90]);
        return $this->json(['ticket' => $ticket]);
    }
    private function actionDigest(Request $r): string
    {
        $payload = $r->request->all();
        foreach (['_csrf_token', '_reauth_action', '_reauth_ticket', 'current_password', 'otp', '_reauth_stage', '_reauth_challenge'] as $key) {
            unset($payload[$key]);
        }
        ksort($payload);
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }
    private function proof(Request $r): void
    {
        if ($r->request->has('_reauth_ticket')) {
            $grant = $r->getSession()->remove('account_step_up');
            $u = $this->user();
            $ticket = (string)$r->request->get('_reauth_ticket', '');
            $version = (int)$this->db->fetchOne('SELECT security_version FROM users WHERE id = ?', [$u->id]);
            if (!is_array($grant) || !preg_match('/^[a-f0-9]{64}$/', $ticket) || !hash_equals($grant['token'], hash('sha256', $ticket)) || $grant['user'] !== $u->id || $grant['version'] !== $version || $grant['expires'] <= time() || $grant['action'] !== $r->getPathInfo() || !hash_equals($grant['digest'], $this->actionDigest($r))) {
                throw new \InvalidArgumentException('Confirme sua identidade novamente para continuar.');
            }
            return;
        }
        $this->verifyPasswordProof($r);
    }
    private function verifyPasswordProof(Request $r, bool $includeMfa = true): void
    {
        $u = $this->user();
        $this->limiter->check('step-up', $r->getClientIp() ?? 'unknown', $u->id, 10);
        $row = $this->db->fetchAssociative('SELECT password_hash FROM users WHERE id = ?', [$u->id]);
        $p = (string)$r->request->get('current_password', '');
        if (strlen($p) > 1024 || !password_verify($this->accounts->normalizePassword($p), $row['password_hash']) || ($includeMfa && $u->mfa && !$this->mfa->verify($u->id, (string)$r->request->get('otp', '')))) {
            $this->accounts->audit($u->id, 'account.proof_failed', 'failure');
            throw new \InvalidArgumentException('Confirme sua senha atual e o código do autenticador, se ativado.');
        }
    }
    private function csrf(Request $r): void
    {
        if (!$this->isCsrfTokenValid('account', $r->request->get('_csrf_token'))) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(403, 'Atualize a página e tente novamente.');
        }
    }
}

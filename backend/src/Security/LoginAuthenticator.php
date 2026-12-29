<?php

declare(strict_types=1);

namespace App\Security;

use App\Service\{AccountService,SessionService,MfaService,AbuseLimiter};
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\{Passport,Badge\UserBadge,Badge\CsrfTokenBadge,Credentials\CustomCredentials};
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\HttpFoundation\{Request,Response,RedirectResponse};
use Symfony\Component\Security\Core\Exception\{AuthenticationException,CustomUserMessageAuthenticationException};

final class LoginAuthenticator extends AbstractLoginFormAuthenticator
{
    private bool $challengeRequired = false;
    public function __construct(private UserProvider $users, private AccountService $accounts, private SessionService $sessions, private MfaService $mfa, private AbuseLimiter $limiter, private \Symfony\Component\Security\Csrf\CsrfTokenManagerInterface $csrf, private \App\Service\SecurityEvents $events, private \App\Service\GoogleOidc $google)
    {
    }
    public function supports(Request $r): bool
    {
        return $r->getPathInfo() === '/entrar' && $r->isMethod('POST') && $r->request->get('_step') !== 'email';
    }
    public function authenticate(Request $r): Passport
    {
        $r->getSession()->remove('google_flow');
        $r->getSession()->remove('google_pending');
        $this->challengeRequired = false;
        if (!$this->csrf->isTokenValid(new \Symfony\Component\Security\Csrf\CsrfToken('login', (string)$r->request->get('_csrf_token', '')))) {
            throw new CustomUserMessageAuthenticationException('Atualize a página e tente novamente.');
        }
        $challenge = $r->getSession()->get('login_mfa');
        $isMfa = $r->request->get('_step') === 'mfa';
        if ($isMfa && (!is_array($challenge) || ($challenge['at'] ?? 0) < time() - 300)) {
            $r->getSession()->remove('login_mfa');
            throw new CustomUserMessageAuthenticationException('Digite sua senha novamente.');
        }
        $email = $isMfa ? $challenge['id'] : mb_substr((string)$r->request->get('email', ''), 0, 254);
        if (!$isMfa) {
            $r->getSession()->remove('login_mfa');
        }
        $password = (string)$r->request->get('password', '');
        $this->limiter->check('login', $r->getClientIp() ?? 'unknown', mb_strtolower(trim($email)), 20);
        return new Passport(new UserBadge($email, function ($identifier) {
            try {
                return $this->users->loadUserByIdentifier($identifier);
            } catch (\Symfony\Component\Security\Core\Exception\UserNotFoundException) {
                // Real Argon2id work for unknown identity; no per-request random hash generation.
                password_verify('invalid', $this->dummyHash());
                throw new CustomUserMessageAuthenticationException('Não foi possível entrar. Confira os dados e a verificação do e-mail.');
            }
        }), new CustomCredentials(function ($password, User $u) use ($r, $isMfa, $challenge) {
            if ($isMfa) {
                if (!$u->verified || !$u->mfa || $u->version !== $challenge['version']
                    || (($challenge['google'] ?? false) && !$this->google->available())) {
                    $r->getSession()->remove('login_mfa');
                    return false;
                }
                if (!$this->mfa->verify($u->id, (string)$r->request->get('otp', ''))) {
                    return false;
                }
                // Only this request proved MFA. A trusted login never renews the device.
                $r->attributes->set('_quati_fresh_mfa', true);
                return true;
            }
            if (strlen($password) > 1024 || !password_verify($this->accounts->normalizePassword($password), $u->getPassword() ?? '') || !$u->verified) {
                return false;
            }
            $this->accounts->rehashIfNeeded($u->id, $u->getPassword() ?? '', $password);
            if ($u->mfa) {
                if ($this->sessions->trusted($r, $u->id)) {
                    return true;
                }
                // A short-lived password proof. Never keep the password or grant a session before MFA.
                $r->getSession()->migrate(true);
                $r->getSession()->set('login_email', $u->email);
                $r->getSession()->set('login_mfa', ['id' => $u->id, 'version' => $u->version, 'at' => time()]);
                $this->challengeRequired = true;
                throw new CustomUserMessageAuthenticationException('Confirme o código de segurança.');
            }
            return true;
        }, $password), [new CsrfTokenBadge('login', (string)$r->request->get('_csrf_token', ''))]);
    }
    private function dummyHash(): string
    {
        return '$argon2id$v=19$m=65536,t=3,p=1$QUFBQUFBQUFBQUFBQUFBQQ$RerLx2xf5E2CBOv9e1VdNnVeio3y1QtzshgQVZrqrjI';
    }
    public function onAuthenticationSuccess(Request $r, TokenInterface $token, string $firewallName): ?Response
    {
        $freshMfa = $r->attributes->get('_quati_fresh_mfa') === true;
        $r->getSession()->remove('login_mfa');
        $r->getSession()->remove('login_email');
        if (!$token->getUser()->hasCpf) {
            if ($r->getSession()->get('registration_security') && !$token->getUser()->mfa) {
                $r->getSession()->set('registration_security_at', time());
            }
            $response = new RedirectResponse('/conta/cpf');
            $this->sessions->start($r, $token->getUser(), $response, $freshMfa);
            return $response;
        }
        if ($r->getSession()->get('registration_security') && !$token->getUser()->mfa) {
            $r->getSession()->set('registration_security_at', time());
            $response = new RedirectResponse('/conta/boas-vindas');
            $this->sessions->start($r, $token->getUser(), $response, $freshMfa);
            return $response;
        }
        $r->getSession()->remove('registration_security');
        $next = $r->getSession()->remove('sso_request');
        $response = new RedirectResponse(is_string($next) && preg_match('/^[a-f0-9]{64}$/', $next) ? '/sso/autorizar?request='.$next : '/conta');
        $this->sessions->start($r, $token->getUser(), $response, $freshMfa);
        return $response;
    }
    public function onAuthenticationFailure(Request $r, AuthenticationException $exception): Response
    {
        if (!$this->challengeRequired) {
            $challenge = $r->getSession()->get('login_mfa');
            $account = is_array($challenge) ? (string)($challenge['id'] ?? '') : mb_substr((string)$r->request->get('email', ''), 0, 254);
            $this->events->failure($r->getClientIp() ?? 'unknown', $account, $r->request->get('_step') === 'mfa');
            $r->getSession()->getFlashBag()->add('error', $r->getSession()->has('login_mfa') ? 'Código inválido ou já utilizado. Tente novamente.' : 'Não foi possível entrar. Confira os dados e a confirmação do e-mail.');
        }
        return new RedirectResponse('/entrar');
    }
    protected function getLoginUrl(Request $r): string
    {
        return '/entrar';
    }
}

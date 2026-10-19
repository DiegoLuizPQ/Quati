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
    private bool $freshMfa = false;
    public function __construct(private UserProvider $users, private AccountService $accounts, private SessionService $sessions, private MfaService $mfa, private AbuseLimiter $limiter)
    {
    }
    public function supports(Request $r): bool
    {
        return $r->getPathInfo() === '/entrar' && $r->isMethod('POST');
    }
    public function authenticate(Request $r): Passport
    {
        $this->freshMfa = false;
        $email = mb_substr((string)$r->request->get('email', ''), 0, 254);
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
        }), new CustomCredentials(function ($password, User $u) use ($r) {
            if (strlen($password) > 1024 || !password_verify($this->accounts->normalizePassword($password), $u->getPassword() ?? '') || !$u->verified) {
                return false;
            }
            $this->accounts->rehashIfNeeded($u->id, $u->getPassword() ?? '', $password);
            if ($u->mfa) {
                if ($this->sessions->trusted($r, $u->id)) {
                    return true;
                }$this->freshMfa = $this->mfa->verify($u->id, (string)$r->request->get('otp', ''));
                return $this->freshMfa;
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
        $next = $r->getSession()->remove('sso_request');
        $response = new RedirectResponse(is_string($next) && preg_match('/^[a-f0-9]{64}$/', $next) ? '/sso/autorizar?request='.$next : '/conta');
        $this->sessions->start($r, $token->getUser(), $response, $this->freshMfa);
        return $response;
    }
    public function onAuthenticationFailure(Request $r, AuthenticationException $exception): Response
    {
        $r->getSession()->getFlashBag()->add('error', 'Não foi possível entrar. Confira e-mail, senha e código de segurança, se ativado.');
        return new RedirectResponse('/entrar');
    }
    protected function getLoginUrl(Request $r): string
    {
        return '/entrar';
    }
}

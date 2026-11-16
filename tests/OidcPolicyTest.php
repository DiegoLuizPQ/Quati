<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\OidcEntryPolicy;
use PHPUnit\Framework\TestCase;

final class OidcPolicyTest extends TestCase
{
    private function valid(): array
    {
        return ['response_type' => 'code','scope' => 'openid email profile','state' => str_repeat('s', 32),'nonce' => str_repeat('n', 32),'code_challenge' => str_repeat('a', 43),'code_challenge_method' => 'S256'];
    }
    public function testOnlyCodePkceAndMinimalScopesAreAllowed(): void
    {
        $p = $this->valid();
        self::assertTrue(OidcEntryPolicy::allowed('/oidc/authorization', 'GET', $p, []));
        foreach ([['response_type' => 'token'],['code_challenge_method' => 'plain'],['scope' => 'openid offline_access'],['nonce' => ''],['state' => ''],['request_uri' => 'https://attacker.example/request'],['prompt' => 'login'],['max_age' => '0']] as $bad) {
            self::assertFalse(OidcEntryPolicy::allowed('/oidc/authorization', 'GET', array_replace($p, $bad), []));
        }
    }
    public function testPrivateScopesFailClosedAtEntryWithoutExplicitTrustedClientPolicy(): void
    {
        $p = $this->valid() + ['client_id' => 'mutum-web'];
        $p['scope'] .= ' goootech:cpf goootech:avatar';
        self::assertFalse(OidcEntryPolicy::allowed('/oidc/authorization', 'GET', $p, []));
        $policy = \App\Service\TrustedOidcClients::fromFile(dirname(__DIR__).'/config/oidc-trusted-clients.php');
        self::assertTrue(OidcEntryPolicy::allowed('/oidc/authorization', 'GET', $p, [], $policy));
        $p['client_id'] = 'external';
        self::assertFalse(OidcEntryPolicy::allowed('/oidc/authorization', 'GET', $p, [], $policy));
    }
    public function testRefreshAndAdministrativeEndpointsAreClosed(): void
    {
        self::assertFalse(OidcEntryPolicy::allowed('/oidc/token', 'POST', [], ['grant_type' => 'refresh_token']));
        self::assertFalse(OidcEntryPolicy::allowed('/oidc/admin/clients', 'GET', [], []));
        self::assertTrue(OidcEntryPolicy::allowed('/oidc/token', 'POST', [], ['grant_type' => 'authorization_code']));
    }
    public function testCancellationAuthenticatorIsNeverExposedViaGet(): void
    {
        self::assertFalse(OidcEntryPolicy::allowed('/quati/cancellation-mfa','GET',[],[]));
        self::assertTrue(OidcEntryPolicy::allowed('/quati/cancellation-mfa','POST',[],[]));
        self::assertFalse(OidcEntryPolicy::allowed('/quati/cancellation-mfa','PUT',[],[]));
        self::assertFalse(OidcEntryPolicy::allowed('/quati/cancellation-mfa','POST',['code'=>'123456'],[]));
    }
    public function testDiscoveryDescribesTheActuallyExposedProfile(): void
    {
        $d = OidcEntryPolicy::discovery(['issuer' => 'https://auth.example','response_types_supported' => ['code','token']]);
        self::assertSame(['code'], $d['response_types_supported']);
        self::assertSame(['S256'], $d['code_challenge_methods_supported']);
        self::assertSame(['authorization_code'], $d['grant_types_supported']);
        self::assertSame('https://auth.example', $d['issuer']);
        self::assertContains('goootech:cpf', $d['scopes_supported']);
        self::assertContains('goootech:avatar', $d['scopes_supported']);
        self::assertSame('https://auth.example/oidc/module.php/quati/profile', $d['goootech_profile_endpoint']);
        self::assertSame('https://auth.example/oidc/module.php/quati/avatar', $d['goootech_avatar_endpoint']);
    }
}

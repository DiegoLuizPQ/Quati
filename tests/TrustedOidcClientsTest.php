<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\{TrustedOidcClients,OidcEntryPolicy};
use PHPUnit\Framework\TestCase;

final class TrustedOidcClientsTest extends TestCase
{
    private function client(): array
    {
        return ['id' => 'mutum-web', 'callback' => 'https://mutum.goootech.net/oidc/callback', 'scopes' => ['openid','email','profile'], 'confidential' => true, 'prompt' => ''];
    }
    public function testOnlyExplicitServerPolicyCanAuthorizeExactRegisteredMetadata(): void
    {
        $policy = TrustedOidcClients::fromFile(dirname(__DIR__).'/config/oidc-trusted-clients.php');
        $client = $this->client();
        self::assertTrue($policy->automatic($client));
        self::assertFalse($policy->automatic(array_replace($client, ['prompt' => 'consent'])));
        self::assertFalse($policy->automatic(array_replace($client, ['id' => 'external', 'name' => 'Mutum', 'official' => true])));
        foreach ([['callback' => 'https://mutum.goootech.net/other'], ['callback' => 'https://mutum.goootech.net.evil.test/oidc/callback'], ['scopes' => ['openid','offline_access']], ['confidential' => false]] as $bad) {
            try { $policy->automatic(array_replace($client, $bad)); self::fail('Unapproved official metadata accepted.'); }
            catch (\InvalidArgumentException) { self::assertTrue(true); }
        }
        self::assertFalse((new TrustedOidcClients([]))->automatic($client));
    }
    public function testGoootechPortalOnlySharesOwnAvatarAndBasicProfile(): void
    {
        $policy = TrustedOidcClients::fromFile(dirname(__DIR__).'/config/oidc-trusted-clients.php');
        $client = array_replace($this->client(), [
            'id' => 'goootech-web',
            'scopes' => array_merge(['openid', 'email', 'profile', 'goootech:avatar'], \App\Service\OidcContinuityPolicy::scopes()),
            'callback' => 'https://goootech.net/oidc/callback.php',
        ]);
        $session = ['openid', 'goootech:session'];
        $policy->assertScopes($client['id'], $client['scopes']);
        foreach (['external', ...(\App\Service\OidcContinuityPolicy::enabled() ? [] : [$client['id']])] as $denied) {
            try {
                $policy->assertScopes($denied, $session);
                self::fail('Continuidade indevida.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        self::assertSame(['redirect_uris' => [$client['callback']], 'scopes' => $client['scopes']],
            $policy->configuration()[$client['id']]);
        self::assertTrue($policy->automatic($client));
        self::assertFalse($policy->automatic(array_replace($client, ['prompt' => 'consent'])));
        self::assertFalse($policy->automatic(array_replace($client, ['id' => 'casaplanejada-test'])));
        self::assertTrue($policy->automatic(['scopes' => ['openid', 'email', 'profile']] + $client));
        self::assertTrue($policy->personalData($client['id'], true, [$client['callback']], $client['scopes'], 'goootech:avatar'));
        self::assertFalse($policy->personalData($client['id'], true, [$client['callback']], ['openid', 'goootech:cpf'], 'goootech:cpf'));
        foreach ([
            ['callback' => $this->client()['callback']],
            ['callback' => 'https://goootech.net/oidc/callback'],
            ['confidential' => false],
            ['scopes' => ['openid', 'goootech:cpf']],
            ['scopes' => ['openid', 'offline_access']],
        ] as $change) {
            try {
                $policy->automatic(array_replace($client, $change));
                self::fail('Metadados indevidos do GoootechPortal aceitos.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
    public function testCasaPlanejadaOnlySharesOwnAvatarAndBasicProfile(): void
    {
        $policy = TrustedOidcClients::fromFile(dirname(__DIR__).'/config/oidc-trusted-clients.php');
        $client = array_replace($this->client(), [
            'id' => 'casaplanejada-web',
            'scopes' => array_merge(['openid', 'email', 'profile', 'goootech:avatar'], \App\Service\OidcContinuityPolicy::scopes()),
            'callback' => 'https://casaplanejada.goootech.net/oidc/callback.php',
        ]);
        $session = ['openid', 'goootech:session'];
        $policy->assertScopes($client['id'], $client['scopes']);
        foreach (['external', ...(\App\Service\OidcContinuityPolicy::enabled() ? [] : [$client['id']])] as $denied) {
            try {
                $policy->assertScopes($denied, $session);
                self::fail('Continuidade indevida.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        self::assertSame(['redirect_uris' => [$client['callback']], 'scopes' => $client['scopes']],
            $policy->configuration()[$client['id']]);
        self::assertTrue($policy->automatic($client));
        self::assertFalse($policy->automatic(array_replace($client, ['prompt' => 'consent'])));
        self::assertFalse($policy->automatic(array_replace($client, ['id' => 'casaplanejada-test'])));
        self::assertTrue($policy->automatic(['scopes' => ['openid', 'email', 'profile']] + $client));
        self::assertTrue($policy->personalData($client['id'], true, [$client['callback']], $client['scopes'], 'goootech:avatar'));
        self::assertFalse($policy->personalData($client['id'], true, [$client['callback']], ['openid', 'goootech:cpf'], 'goootech:cpf'));
        foreach ([
            ['callback' => $this->client()['callback']],
            ['callback' => 'https://casaplanejada.goootech.net/oidc/callback'],
            ['confidential' => false],
            ['scopes' => ['openid', 'goootech:cpf']],
            ['scopes' => ['openid', 'offline_access']],
        ] as $change) {
            try {
                $policy->automatic(array_replace($client, $change));
                self::fail('Metadados indevidos do CasaPlanejada aceitos.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
    public function testMalformedPolicyFailsClosed(): void
    {
        foreach ([['redirect_uris' => ['https://*.goootech.net/callback'], 'scopes' => ['openid']], ['redirect_uris' => ['http://mutum.goootech.net/callback'], 'scopes' => ['openid']], ['redirect_uris' => ['https://mutum.goootech.net/callback'], 'scopes' => ['offline_access']]] as $rule) {
            try { new TrustedOidcClients(['mutum-web' => $rule]); self::fail('Invalid policy accepted.'); }
            catch (\RuntimeException) { self::assertTrue(true); }
        }
    }
    public function testNativeProcessingReturnIsStrictlyBoundToNativeStateParameter(): void
    {
        self::assertTrue(OidcEntryPolicy::allowed('/oidc/authorization', 'GET', ['AuthProcId' => '_'.str_repeat('a', 40)], []));
        foreach ([['AuthProcId' => ['invalid']], ['AuthProcId' => 'https://evil.test'], ['AuthProcId' => '_aaaa', 'client_id' => 'mutum-web'], ['AuthState' => '_aaaa']] as $bad) {
            self::assertFalse(OidcEntryPolicy::allowed('/oidc/authorization', 'GET', $bad, []));
        }
    }
}

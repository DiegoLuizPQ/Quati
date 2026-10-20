<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\OidcConsent;
use PHPUnit\Framework\TestCase;

final class OidcConsentTest extends TestCase
{
    public function testDisplayUsesRegisteredOriginAndOnlyRequestedClaims(): void
    {
        $callback = 'https://produto.example:8443/callback?private=ignored';
        $client = OidcConsent::describe('product', 'Produto', [$callback], $callback, 'openid email');
        self::assertSame('Produto', $client['name']);
        self::assertSame('https://produto.example:8443', $client['origin']);
        self::assertSame(['Identificador da conta', 'E-mail confirmado'], $client['claims']);
        self::assertSame(['Identificador da conta'], OidcConsent::describe('product', 'Produto', [$callback], $callback, 'openid')['claims']);
        self::assertContains('Nome', OidcConsent::describe('product', 'Produto', [$callback], $callback, 'openid profile')['claims']);
    }

    public function testUnregisteredCallbackAndUnsupportedScopesAreRejected(): void
    {
        foreach ([['https://attacker.example/callback', 'openid'], ['https://produto.example/callback', 'openid offline_access']] as [$callback, $scope]) {
            try {
                OidcConsent::describe('product', 'Produto', ['https://produto.example/callback'], $callback, $scope);
                self::fail('Invalid transaction accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\{Crypto, OidcDiagnostics, SecurityEvents};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class OidcDiagnosticsTest extends TestCase
{
    public function testDiagnosticCorrelatesStagesWithoutRecordingCredentialsOrExceptionMessages(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $crypto = new Crypto(['v1' => base64_encode(random_bytes(32))], 'v1', ['v1' => base64_encode(random_bytes(32))], 'v1', base64_encode(random_bytes(32)));
        $dir = dirname(__DIR__).'/var/oidc-diagnostic-test-'.bin2hex(random_bytes(8));
        try {
            $diagnostics = new OidcDiagnostics($crypto, new SecurityEvents($db, $crypto, new NullLogger(), $dir));
            $flow = bin2hex(random_bytes(32));
            $secret = 'password cookie ticket cpf email@example.invalid';
            $reference = $diagnostics->record($flow, 'state_load', 'failed', new \RuntimeException($secret), ['op_php_cookie_present' => false, 'state_present' => false, 'password' => $secret]);
            self::assertSame($reference, $diagnostics->record($flow, 'ticket_committed', 'success'));
            self::assertNotSame($reference, $diagnostics->record(bin2hex(random_bytes(32)), 'origin', 'rejected'));
            $content = file_get_contents(glob($dir.'/*.jsonl')[0]);
            self::assertStringNotContainsString($secret, $content);
            self::assertStringNotContainsString($flow, $content);
            self::assertStringNotContainsString('password', $content);
            $record = json_decode(explode("\n", $content)[0], true, 32, JSON_THROW_ON_ERROR);
            self::assertSame('RuntimeException', $record['event']['error_class']);
            self::assertSame('state_load', $record['event']['stage']);
            self::assertFalse($record['event']['op_php_cookie_present']);
            self::assertMatchesRegularExpression('/^[a-f0-9]{24}$/', $reference);
            self::assertSame(0700, fileperms($dir) & 0777);
            self::assertSame(0600, fileperms(glob($dir.'/*.jsonl')[0]) & 0777);
        } finally {
            foreach (glob($dir.'/*') as $file) { unlink($file); }
            if (is_dir($dir)) { rmdir($dir); }
            $db->close();
        }
    }
}

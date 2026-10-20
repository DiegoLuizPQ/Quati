<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\{Crypto,SecurityEvents};
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\{LoggerInterface,NullLogger};
use Symfony\Component\Filesystem\Filesystem;

final class SecurityEventsTest extends TestCase
{
    public function testModifiedRecordsAreDetectedAndRetentionDoesNotDeleteOtherFiles(): void
    {
        $dir = dirname(__DIR__).'/var/security-test-'.bin2hex(random_bytes(8));
        $crypto = new Crypto(['v1' => base64_encode(random_bytes(32))], 'v1', ['v1' => base64_encode(random_bytes(32))], 'v1', base64_encode(random_bytes(32)));
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $events = new SecurityEvents($db, $crypto, new NullLogger(), $dir);
        try {
            $events->record('login.failed', ['result' => 'failure']);
            self::assertTrue($events->verify());
            $path = $dir.'/security-'.gmdate('Y-m-d').'.jsonl';
            $original = file_get_contents($path);
            file_put_contents($path, str_replace('login.failed', 'login.success', $original));
            self::assertFalse($events->verify());
            file_put_contents($path, $original);
            file_put_contents($dir.'/security-2000-01-01.jsonl', $original);
            file_put_contents($dir.'/keep.enc', 'preserve');
            $events->prune();
            self::assertFileDoesNotExist($dir.'/security-2000-01-01.jsonl');
            self::assertFileExists($path);
            self::assertFileExists($dir.'/keep.enc');
            self::assertTrue($events->verify());
        } finally {
            (new Filesystem())->remove($dir);
            $db->close();
        }
    }

    public function testUnavailableJournalReportsSanitizedOperationalError(): void
    {
        $path = dirname(__DIR__).'/var/security-blocked-'.bin2hex(random_bytes(8));
        file_put_contents($path, 'not a directory');
        $crypto = new Crypto(['v1' => base64_encode(random_bytes(32))], 'v1', ['v1' => base64_encode(random_bytes(32))], 'v1', base64_encode(random_bytes(32)));
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('quati.security.storage_unavailable');
        try {
            (new SecurityEvents($db, $crypto, $logger, $path))->record('login.failed');
        } finally {
            unlink($path);
            $db->close();
        }
    }
}

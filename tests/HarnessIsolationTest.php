<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;

final class HarnessIsolationTest extends TestCase
{
    public function testPhpHelpersRefuseExecutionInTheInstallationBeforeLoadingDependencies(): void
    {
        $root = dirname(__DIR__);
        foreach (['seed.php', 'verify-id-token.php', 'token-constraints.php', 'router.php', 'reset-scenario-limits.php'] as $script) {
            $pipes = [];
            $process = proc_open([PHP_BINARY, '-c', php_ini_loaded_file(), $root.'/tests/'.$script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
            self::assertIsResource($process);
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(1, proc_close($process), $script);
            self::assertSame('', $stdout, $script);
            self::assertStringContainsString('Execução recusada', $stderr, $script);
        }
    }
}

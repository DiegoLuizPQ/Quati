<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;

final class SetupTest extends TestCase
{
    public function testSecretGeneratorUsesDistinctKeysAndNeverOverwrites(): void
    {
        $root = dirname(__DIR__);
        $dir = $root.'/var/setup-'.bin2hex(random_bytes(8));
        mkdir($dir.'/bin', 0700, true);
        copy($root.'/bin/generate-secrets', $dir.'/bin/generate-secrets');
        copy($root.'/.env.example', $dir.'/.env.example');
        try {
            exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($dir.'/bin/generate-secrets').' 2>&1', $output, $code);
            self::assertSame(0, $code);
            $first = file_get_contents($dir.'/.env');
            $values = (new Dotenv())->parse($first);
            $data = json_decode($values['DATA_KEYS'], true, 8, JSON_THROW_ON_ERROR);
            $mfa = json_decode($values['MFA_KEYS'], true, 8, JSON_THROW_ON_ERROR);
            self::assertNotSame($data['v1'], $mfa['v1']);
            self::assertNotSame($values['EMAIL_INDEX_KEY'], $data['v1']);
            self::assertSame(32, strlen(base64_decode($data['v1'])));
            self::assertStringStartsWith('$argon2id$', $values['SSP_ADMIN_PASSWORD_HASH']);
            self::assertSame('0', $values['SSO_ENABLED']);
            self::assertSame(0600, fileperms($dir.'/.env') & 0777);
            exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($dir.'/bin/generate-secrets').' 2>&1', $ignored, $second);
            self::assertSame(1, $second);
            self::assertSame($first, file_get_contents($dir.'/.env'));
        } finally {
            (new Filesystem())->remove($dir);
        }
    }
}

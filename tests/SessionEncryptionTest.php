<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class SessionEncryptionTest extends TestCase
{
    public function testNativeStorageEncryptsRestoresAndRejectsTamperingOrLegacySessions(): void
    {
        $root = dirname(__DIR__);
        $dir = $root.'/var/session-check-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        try {
            // Each request is a separate PHP process, exercising native serialization and locking.
            $script = <<<'PHP'
<?php
require $argv[1].'/vendor/autoload.php';
$keys = ['v1'=>base64_encode(str_repeat('D',32)), 'v2'=>base64_encode(str_repeat('E',32))];
$active = str_contains($argv[4], 'rotated') ? 'v2' : 'v1';
$crypto = new App\Service\Crypto($keys, $active, ['v1'=>base64_encode(str_repeat('M',32))], 'v1', base64_encode(str_repeat('I',32)));
$handler = new App\Service\EncryptedSessionHandler($crypto, $argv[2]);
session_set_save_handler(new Symfony\Component\HttpFoundation\Session\Storage\Handler\StrictSessionHandler($handler), true);
ini_set('session.use_cookies','0');
ini_set('session.cache_limiter','');
session_id($argv[3]);
session_start();
if ($argv[4] === 'write') $_SESSION['registration'] = ['email'=>'sensitive@example.test','name'=>'Nome reservado'];
echo json_encode($_SESSION);
session_write_close();
PHP;
            file_put_contents($dir.'/request.php', $script);
            $request = function (string $id, string $action) use ($root, $dir): array {
                $args = [PHP_BINARY, '-c', php_ini_loaded_file(), $dir.'/request.php', $root, $dir.'/sessions', $id, $action];
                exec(implode(' ', array_map('escapeshellarg', $args)).' 2>&1', $lines, $status);
                self::assertSame(0, $status, implode("\n", $lines));
                return json_decode(implode("\n", $lines), true, 16, JSON_THROW_ON_ERROR);
            };
            $id = bin2hex(random_bytes(16));
            $request($id, 'write');
            $path = $dir.'/sessions/sess_'.$id;
            $cipher = file_get_contents($path);
            self::assertStringNotContainsString('sensitive@example.test', $cipher);
            self::assertStringNotContainsString('Nome reservado', $cipher);
            self::assertSame(0700, fileperms(dirname($path)) & 0777);
            self::assertSame(0600, fileperms($path) & 0777);
            self::assertSame('sensitive@example.test', $request($id, 'read')['registration']['email']);
            self::assertSame('sensitive@example.test', $request($id, 'read-rotated')['registration']['email']);
            $other = bin2hex(random_bytes(16));
            file_put_contents($dir.'/sessions/sess_'.$other, $cipher);
            self::assertEmpty($request($other, 'read'), 'A ciphertext copied to another session must not restore it.');
            file_put_contents($path, substr($cipher, 0, -4).'bad!');
            self::assertEmpty($request($id, 'read'));
            file_put_contents($path, 'registration|s:4:"leak";');
            self::assertEmpty($request($id, 'read'), 'Legacy plaintext must not be trusted.');
            $request($id, 'write');
            self::assertSame('sensitive@example.test', $request($id, 'read')['registration']['email']);
        } finally {
            (new Filesystem())->remove($dir);
        }
    }
}

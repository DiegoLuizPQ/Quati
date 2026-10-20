<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\{AvatarService,Crypto};
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class AvatarTest extends TestCase
{
    private AvatarService $avatars;
    private Crypto $crypto;
    private string $dir;
    private const ID = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/quati-avatar-'.bin2hex(random_bytes(12));
        mkdir($this->dir, 0700);
        $this->crypto = new Crypto(['v1' => base64_encode(random_bytes(32))], 'v1', ['v1' => base64_encode(random_bytes(32))], 'v1', base64_encode(random_bytes(32)));
        $this->avatars = new AvatarService($this->crypto, $this->dir.'/private');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/private/*') ?: [] as $p) {
            unlink($p);
        }
        foreach (glob($this->dir.'/*') ?: [] as $p) {
            is_dir($p) ? rmdir($p) : unlink($p);
        }
        rmdir($this->dir);
    }

    private function file(string $bytes, string $name = 'foto.png'): UploadedFile
    {
        $path = $this->dir.'/'.bin2hex(random_bytes(8));
        file_put_contents($path, $bytes);
        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(120, 80);
        imagefilledrectangle($image, 0, 0, 59, 79, 0xff0000);
        imagefilledrectangle($image, 60, 0, 119, 79, 0x0000ff);
        ob_start();
        imagepng($image);
        $data = ob_get_clean();
        imagedestroy($image);
        return $data;
    }

    public function testOnlyReencodedEncryptedPixelsAreStoredAndReplaced(): void
    {
        $original = $this->png().'PRIVATE_METADATA_123';
        $this->avatars->save(self::ID, $this->file($original), 0, 0.5, 2);
        $files = glob($this->dir.'/private/*');
        self::assertCount(1, $files);
        self::assertStringEndsWith('.enc', $files[0]);
        self::assertSame(0600, fileperms($files[0]) & 0777);
        self::assertSame(0700, fileperms(dirname($files[0])) & 0777);
        $cipher = file_get_contents($files[0]);
        self::assertStringNotContainsString('PRIVATE_METADATA_123', $cipher);
        self::assertFalse(str_starts_with($cipher, "\xff\xd8"));
        $jpeg = $this->avatars->read(self::ID);
        self::assertStringNotContainsString('PRIVATE_METADATA_123', $jpeg);
        self::assertSame('image/jpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($jpeg));
        self::assertSame([384,384], array_slice(getimagesizefromstring($jpeg), 0, 2));
        $image = imagecreatefromstring($jpeg);
        self::assertGreaterThan(200, (imagecolorat($image, 192, 192) >> 16) & 255);
        imagedestroy($image);
        $this->avatars->save(self::ID, $this->file($this->png()), 1, 0.5, 2, 180);
        self::assertCount(1, glob($this->dir.'/private/*'));
        self::assertNotSame($cipher, file_get_contents($files[0]));
        self::assertNull($this->avatars->read('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb'));
        $this->avatars->remove(self::ID);
        self::assertNull($this->avatars->read(self::ID));
        self::assertCount(0, glob($this->dir.'/private/*'));
    }

    public function testInvalidInputsNeverReplaceAnExistingPhoto(): void
    {
        $this->avatars->save(self::ID, $this->file($this->png()));
        $before = $this->avatars->read(self::ID);
        $hugeHeader = substr_replace($this->png(), pack('NN', 9000, 9000), 16, 8);
        foreach ([[$this->png(), 'foto.php'], ['<svg xmlns="http://www.w3.org/2000/svg"/>', 'foto.png'], ["<?php echo 'x';", 'foto.jpg'], [str_repeat('x', AvatarService::MAX_BYTES + 1), 'foto.png'], [$hugeHeader, 'foto.png']] as [$bytes,$name]) {
            try {
                $this->avatars->save(self::ID, $this->file($bytes, $name));
                self::fail('Arquivo inválido aceito.');
            } catch (\InvalidArgumentException) {
                self::assertSame($before, $this->avatars->read(self::ID));
            }
        }
        foreach ([[NAN,0.5,1,0], [-1,0.5,1,0], [0.5,0.5,4,0], [0.5,0.5,1,45]] as [$x,$y,$zoom,$rotation]) {
            try {
                $this->avatars->save(self::ID, $this->file($this->png()), $x, $y, $zoom, $rotation);
                self::fail('Corte inválido aceito.');
            } catch (\InvalidArgumentException) {
                self::assertSame($before, $this->avatars->read(self::ID));
            }
        }
    }

    public function testCipherIsBoundToItsOwnerAndTamperingIsRejected(): void
    {
        $this->avatars->save(self::ID, $this->file($this->png()));
        $path = glob($this->dir.'/private/*')[0];
        $cipher = file_get_contents($path);
        try {
            $this->crypto->decrypt($cipher, 'avatar:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb');
            self::fail('Cifra de outra conta aceita.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        $data = json_decode($cipher, true);
        $bytes = base64_decode($data['c']);
        $bytes[0] = chr(ord($bytes[0]) ^ 1);
        $data['c'] = base64_encode($bytes);
        file_put_contents($path, json_encode($data));
        $this->expectException(\RuntimeException::class);
        $this->avatars->read(self::ID);
    }

    public function testJpegOrientationAndWebpAreNormalizedWithoutExif(): void
    {
        $image = imagecreatefromstring($this->png());
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();
        foreach ([1 => true,2 => false,3 => false,4 => true,5 => true,6 => true,7 => false,8 => false] as $orientation => $red) {
            // Minimal EXIF IFD, little-endian, one orientation tag.
            $exif = "Exif\0\0II\x2a\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0".pack('v', $orientation)."\0\0\0\0\0\0";
            $oriented = substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
            $this->avatars->save(self::ID, $this->file($oriented, 'phone.jpg'), 0, 0, 3);
            $result = $this->avatars->read(self::ID);
            self::assertStringNotContainsString('Exif', $result);
            $pixels = imagecreatefromstring($result);
            $color = imagecolorat($pixels, 192, 192);
            self::assertGreaterThan(200, $red ? ($color >> 16) & 255 : $color & 255, 'Orientation '.$orientation);
            imagedestroy($pixels);
        }
        ob_start();
        imagewebp($image);
        $webp = ob_get_clean();
        imagedestroy($image);
        $this->avatars->save(self::ID, $this->file($webp, 'photo.webp'));
        self::assertSame('image/jpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($this->avatars->read(self::ID)));
    }
}

<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Re-encoded pixels only; encrypted files never enter the public directory. */
final class AvatarService
{
    public const MAX_BYTES = 4194304;
    public const MAX_PIXELS = 16000000;

    public function __construct(private Crypto $crypto, private string $directory)
    {
    }

    private function path(string $id): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new \InvalidArgumentException('Conta inválida.');
        }
        return $this->directory.'/'.$this->crypto->index('avatar-file:'.$id).'.enc';
    }

    public function exists(string $id): bool
    {
        return is_file($this->path($id)) && !is_link($this->path($id));
    }

    public function read(string $id): ?string
    {
        if (!$this->exists($id)) {
            return null;
        }
        $cipher = file_get_contents($this->path($id), false, null, 0, 2097152);
        if ($cipher === false) {
            throw new \RuntimeException('Não foi possível ler a foto.');
        }
        return $this->crypto->decrypt($cipher, 'avatar:'.$id);
    }

    public function remove(string $id): void
    {
        $path = $this->path($id);
        if (is_file($path) && !unlink($path)) {
            throw new \RuntimeException('Não foi possível remover a foto.');
        }
    }

    public function save(string $id, UploadedFile $file, float $x = 0.5, float $y = 0.5, float $zoom = 1, int $rotation = 0): void
    {
        $path = $this->path($id);
        if (!$file->isValid() || $file->getSize() < 1 || $file->getSize() > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Escolha uma foto de até 4 MB.');
        }
        if (!is_finite($x) || !is_finite($y) || !is_finite($zoom) || $x < 0 || $x > 1 || $y < 0 || $y > 1 || $zoom < 1 || $zoom > 3 || !in_array($rotation, [0,90,180,270], true)) {
            throw new \InvalidArgumentException('O ajuste da foto é inválido.');
        }
        $allowed = ['jpg' => 'image/jpeg','jpeg' => 'image/jpeg','png' => 'image/png','webp' => 'image/webp'];
        $extension = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        $info = @getimagesize($file->getPathname());
        if (!isset($allowed[$extension]) || $allowed[$extension] !== $mime || !$info || ($info['mime'] ?? '') !== $mime) {
            throw new \InvalidArgumentException('Escolha uma imagem JPG, PNG ou WebP válida.');
        }
        [$width,$height] = $info;
        if ($width < 32 || $height < 32 || $width > 8192 || $height > 8192 || $width * $height > self::MAX_PIXELS) {
            throw new \InvalidArgumentException('Use uma foto com pelo menos 32 pixels por lado e até 16 megapixels.');
        }
        // Bound decoded memory before invoking the image parser, including working buffers.
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        if ($limit > 0 && memory_get_usage(true) + $width * $height * 6 + 24 * 1048576 > $limit) {
            throw new \InvalidArgumentException('Esta foto é grande demais. Escolha uma versão menor.');
        }
        $source = @imagecreatefromstring(file_get_contents($file->getPathname()));
        if (!$source) {
            throw new \InvalidArgumentException('Não foi possível abrir a foto. Escolha outra imagem.');
        }
        $output = null;
        try {
            // Reduce before orientation/crop to keep further working buffers small.
            if (max($width, $height) > 1536) {
                $scaled = imagescale($source, (int)round($width * min(1, 1536 / max($width, $height))), -1, IMG_BILINEAR_FIXED);
                if (!$scaled) {
                    throw new \RuntimeException('Não foi possível ajustar a foto.');
                }
                imagedestroy($source);
                $source = $scaled;
            }
            $orientation = $mime === 'image/jpeg' ? (int)(@exif_read_data($file->getPathname())['Orientation'] ?? 1) : 1;
            if (in_array($orientation, [2,4,5,7], true)) {
                imageflip($source, in_array($orientation, [2,5,7], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
            }
            $angle = match ($orientation) {
                3 => 180, 6,7 => 270, 5,8 => 90, default => 0
            };
            $angle = ($angle - $rotation + 360) % 360;
            if ($angle !== 0) {
                $rotated = imagerotate($source, $angle, 0xffffff);
                if (!$rotated) {
                    throw new \RuntimeException('Não foi possível girar a foto.');
                }
                imagedestroy($source);
                $source = $rotated;
            }
            $w = imagesx($source);
            $h = imagesy($source);
            $side = max(1, (int)round(min($w, $h) / $zoom));
            $output = imagecreatetruecolor(384, 384);
            imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255));
            imagecopyresampled($output, $source, 0, 0, (int)round(($w - $side) * $x), (int)round(($h - $side) * $y), 384, 384, $side, $side);
            ob_start();
            try {
                if (!imagejpeg($output, null, 85)) {
                    throw new \RuntimeException('Não foi possível preparar a foto.');
                }
                $jpeg = ob_get_contents();
            } finally {
                ob_end_clean();
            }
        } finally {
            imagedestroy($source);
            if ($output) {
                imagedestroy($output);
            }
        }
        $cipher = $this->crypto->encrypt($jpeg, 'avatar:'.$id);
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Não foi possível guardar a foto.');
        }
        $temp = $this->directory.'/'.bin2hex(random_bytes(24)).'.tmp';
        $handle = @fopen($temp, 'x+b');
        if (!$handle) {
            throw new \RuntimeException('Não foi possível guardar a foto.');
        }
        try {
            if (!chmod($temp, 0600) || fwrite($handle, $cipher) !== strlen($cipher) || !fflush($handle)) {
                throw new \RuntimeException('Não foi possível guardar a foto.');
            }
            fclose($handle);
            $handle = null;
            if (!rename($temp, $path)) {
                throw new \RuntimeException('Não foi possível salvar a foto.');
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}

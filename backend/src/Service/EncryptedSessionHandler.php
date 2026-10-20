<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\Session\Storage\Handler\NativeFileSessionHandler;

/** Keep PHP's native file locking; encrypt the complete serialized session before storage. */
final class EncryptedSessionHandler extends NativeFileSessionHandler
{
    public function __construct(private Crypto $crypto, string $directory)
    {
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Não foi possível preparar as sessões.');
        }
        if (!chmod($directory, 0700)) {
            throw new \RuntimeException('Não foi possível proteger as sessões.');
        }
        parent::__construct('0;0600;'.$directory);
    }

    public function read(#[\SensitiveParameter] string $id): string|false
    {
        $data = parent::read($id);
        if ($data === false || $data === '') {
            return $data;
        }
        try {
            return $this->crypto->decrypt($data, 'session:'.$id);
        } catch (\Throwable) {
            // Legacy plaintext, unknown keys or tampering must never restore authentication.
            return '';
        }
    }

    public function write(#[\SensitiveParameter] string $id, string $data): bool
    {
        return parent::write($id, $this->crypto->encrypt($data, 'session:'.$id));
    }
}

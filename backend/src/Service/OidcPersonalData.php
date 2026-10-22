<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\{JsonResponse,Response};

/** Private resource response: never passed to the OP claims mapper or token persistence. */
final class OidcPersonalData
{
    public const SCOPES = ['goootech:cpf', 'goootech:avatar'];
    public const MAX_IMAGE_BYTES = 1048576;

    public function __construct(private Connection $db, private Crypto $crypto, private AvatarService $avatars)
    {
    }
    public function response(string $resource, string $id, string $issuer): Response
    {
        $user = $this->db->fetchAssociative('SELECT cpf_cipher FROM users WHERE id = ? AND status = ? AND verified_at IS NOT NULL', [$id, 'active']);
        if (!$user) {
            return self::error('invalid_token', 401);
        }
        if ($resource === 'profile') {
            $cpf = $user['cpf_cipher'] === null ? null : Cpf::normalize($this->crypto->decrypt($user['cpf_cipher'], 'cpf:'.$id));
            return new JsonResponse(['iss' => $issuer, 'sub' => $id, 'cpf' => $cpf, 'cpf_verified' => false], 200, self::headers());
        }
        if ($resource !== 'avatar') {
            return self::error('invalid_request', 400);
        }
        $image = $this->avatars->read($id);
        if ($image === null) {
            return self::error('avatar_not_found', 404);
        }
        $info = @getimagesizefromstring($image);
        if (strlen($image) > self::MAX_IMAGE_BYTES || !$info || ($info['mime'] ?? '') !== 'image/jpeg' || $info[0] !== 384 || $info[1] !== 384) {
            throw new \RuntimeException('Foto indisponível.');
        }
        return new Response($image, 200, self::headers() + ['Content-Type' => 'image/jpeg', 'Content-Length' => (string)strlen($image), 'Content-Disposition' => 'inline; filename="avatar.jpg"']);
    }
    public static function headers(): array
    {
        return ['Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'Vary' => 'Authorization', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer', 'Cross-Origin-Resource-Policy' => 'same-origin', 'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'"];
    }
    public static function error(string $error, int $status, ?string $scope = null): Response
    {
        $headers = self::headers();
        if ($status === 401 || $status === 403) {
            $headers['WWW-Authenticate'] = 'Bearer error="'.$error.'"'.($scope ? ', scope="'.$scope.'"' : '');
        }
        return new JsonResponse(['error' => $error], $status, $headers);
    }
}

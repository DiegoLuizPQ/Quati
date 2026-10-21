<?php

declare(strict_types=1);

namespace App\Security;

use App\Service\{Crypto,AccountService};
use Symfony\Component\Security\Core\User\{UserInterface,UserProviderInterface};
use Symfony\Component\Security\Core\Exception\{UserNotFoundException,UnsupportedUserException};
use Doctrine\DBAL\Connection;

final class UserProvider implements UserProviderInterface
{
    public function __construct(private Connection $db, private Crypto $crypto)
    {
    }
    public function loadUserByIdentifier(string $identifier): User
    {
        $row = $this->db->fetchAssociative('SELECT * FROM users WHERE id = ? OR email_lookup = ?', [$identifier,$this->crypto->lookup($identifier)]);
        if (!$row || $row['status'] !== 'active') {
            throw new UserNotFoundException();
        }
        $user = new User($row['id'], $this->crypto->decrypt($row['email_cipher'], 'email:'.$row['id']), $this->crypto->decrypt($row['name_cipher'], 'name:'.$row['id']), $row['password_hash'], (bool)$row['verified_at'], (int)$row['security_version'], (bool)$row['totp_cipher']);
        $user->hasCpf = !empty($row['cpf_cipher']) && !empty($row['cpf_lookup']);
        return $user;
    }
    public function refreshUser(UserInterface $user): User
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException();
        }return $this->loadUserByIdentifier($user->id);
    }
    public function supportsClass(string $class): bool
    {
        return $class === User::class;
    }
}

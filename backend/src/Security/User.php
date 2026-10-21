<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\{UserInterface,PasswordAuthenticatedUserInterface,EquatableInterface};

final class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public bool $hasCpf = false;
    public function __construct(public string $id, public string $email, public string $name, private ?string $password, public bool $verified, public int $version, public bool $mfa)
    {
    }
    public function getUserIdentifier(): string
    {
        return $this->id;
    }
    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }
    public function getPassword(): ?string
    {
        return $this->password;
    }
    public function eraseCredentials(): void
    {
    }
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self && $this->id === $user->id && $this->version === $user->version && $user->verified;
    }
    public function __serialize(): array
    {
        return ['id' => $this->id,'email' => '','name' => '','password' => null,'verified' => $this->verified,'version' => $this->version,'mfa' => $this->mfa];
    }
    public function __unserialize(array $data): void
    {
        foreach ($data as $k => $v) {
            $this->$k = $v;
        }
    }
}

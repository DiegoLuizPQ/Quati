<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Mailer\{Mailer,MailerInterface,Transport};

final class MailFactory
{
    public static function create(string $dsn): MailerInterface
    {
        return new Mailer(Transport::fromDsn($dsn));
    }
}

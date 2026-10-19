<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\{Connection,DriverManager};
use Doctrine\DBAL\Tools\DsnParser;

final class DatabaseFactory
{
    public static function connect(string $url): Connection
    {
        $params = (new DsnParser(['mysql' => 'pdo_mysql','sqlite' => 'pdo_sqlite']))->parse($url);
        $params['driverOptions'] = [\PDO::ATTR_EMULATE_PREPARES => false];
        if (($params['driver'] ?? '') === 'pdo_mysql') {
            $ca = (string)($_SERVER['MYSQL_SSL_CA'] ?? getenv('MYSQL_SSL_CA') ?: '');
            if ($ca !== '') {
                $params['driverOptions'][\PDO::MYSQL_ATTR_SSL_CA] = $ca;
                $params['driverOptions'][\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            } elseif (!in_array($params['host'] ?? 'localhost', ['localhost','127.0.0.1','::1'], true)) {
                throw new \RuntimeException('MySQL remoto exige MYSQL_SSL_CA e verificação de certificado.');
            }
        }
        $c = DriverManager::getConnection($params);
        if (($params['driver'] ?? '') === 'pdo_sqlite') {
            $c->executeStatement('PRAGMA foreign_keys = ON');
        }
        return $c;
    }
}

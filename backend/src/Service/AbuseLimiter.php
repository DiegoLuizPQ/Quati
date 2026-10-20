<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class AbuseLimiter
{
    public function __construct(private Connection $db, private Crypto $crypto, private SecurityEvents $events)
    {
    }
    public function check(string $action, string $ip, string $account = '', int $limit = 10): void
    {
        foreach (['ip:'.$ip,'account:'.$account] as $part) {
            if ($part === 'account:') {
                continue;
            }$bucket = $this->crypto->index($action.':'.intdiv(time(), 900).':'.$part);
            try {
                $this->db->insert('abuse_buckets', ['bucket' => $bucket,'hits' => 0,'expires_at' => time() + 900]);
            } catch (UniqueConstraintViolationException) {
            }
            $this->db->executeStatement('UPDATE abuse_buckets SET hits = hits + 1 WHERE bucket = ?', [$bucket]);
            if ((int)$this->db->fetchOne('SELECT hits FROM abuse_buckets WHERE bucket = ?', [$bucket]) > $limit) {
                $this->events->blocked($action, $ip, $account);
                throw new TooManyRequestsHttpException(900, 'Muitas tentativas. Aguarde alguns minutos e tente novamente.');
            }
        }
    }
}

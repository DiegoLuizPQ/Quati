<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

/** Pseudonymous operational records. No request bodies, cookies, passwords or raw addresses. */
final class SecurityEvents
{
    public function __construct(private Connection $db, private Crypto $crypto, private LoggerInterface $logger, private string $directory)
    {
    }

    public function record(string $action, array $details = []): void
    {
        $record = ['id' => AccountService::id(), 'at' => time(), 'action' => $action] + $details;
        $json = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $line = json_encode(['event' => $record, 'mac' => $this->crypto->index('security-event:'.$json)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            $this->logger->error('quati.security.storage_unavailable');
            return;
        }
        $path = $this->directory.'/security-'.gmdate('Y-m-d').'.jsonl';
        $oldMask = umask(0077);
        try {
            $file = @fopen($path, 'ab');
        } finally {
            umask($oldMask);
        }
        if ($file === false) {
            $this->logger->error('quati.security.storage_unavailable');
            return;
        }
        try {
            if (!flock($file, LOCK_EX) || fwrite($file, $line) !== strlen($line) || !fflush($file)) {
                $this->logger->error('quati.security.write_failed');
            }
        } finally {
            fclose($file);
        }
    }

    public function failure(string $ip, string $account, bool $mfa): void
    {
        $ipKey = $this->crypto->index('security-ip:'.$ip);
        $accountKey = $this->crypto->index('security-account:'.$this->crypto->normalizeEmail($account));
        $action = $mfa ? 'login.mfa_failed' : 'login.failed';
        $user = $mfa
            ? $this->db->fetchOne('SELECT id FROM users WHERE id = ?', [$account])
            : $this->db->fetchOne('SELECT id FROM users WHERE email_lookup = ?', [$this->crypto->lookup($account)]);
        $this->db->insert('audit_events', ['id' => AccountService::id(), 'user_id' => $user ?: null, 'action' => $action, 'result' => 'failure', 'created_at' => time()]);
        $this->record($action, ['ip_key' => $ipKey, 'account_key' => $accountKey]);
        foreach (['ip' => $ipKey, 'account' => $accountKey] as $kind => $key) {
            if ($kind === 'account' && $account === '') {
                continue;
            }
            $bucket = $this->crypto->index('security-failures:'.$kind.':'.$key.':'.intdiv(time(), 900));
            try {
                $this->db->insert('abuse_buckets', ['bucket' => $bucket, 'hits' => 0, 'expires_at' => time() + 900]);
            } catch (UniqueConstraintViolationException) {
            }
            $this->db->executeStatement('UPDATE abuse_buckets SET hits = hits + 1 WHERE bucket = ?', [$bucket]);
            // Conditional claim avoids duplicate alerts when requests arrive concurrently.
            if ($this->db->executeStatement('UPDATE abuse_buckets SET hits = 6 WHERE bucket = ? AND hits = 5', [$bucket]) === 1) {
                $this->record('login.attack_detected', ['dimension' => $kind, 'subject_key' => $key]);
                $this->logger->warning('quati.security.attack_detected', ['dimension' => $kind, 'subject_key' => $key]);
            }
        }
    }

    public function blocked(string $action, string $ip, string $account): void
    {
        $this->record('rate_limit.blocked', ['operation' => $action, 'ip_key' => $this->crypto->index('security-ip:'.$ip), 'account_key' => $this->crypto->index('security-account:'.$this->crypto->normalizeEmail($account))]);
    }

    public function verify(): bool
    {
        foreach (glob($this->directory.'/security-????-??-??.jsonl') ?: [] as $path) {
            $file = fopen($path, 'rb');
            if ($file === false) {
                return false;
            }
            try {
                if (!flock($file, LOCK_SH)) {
                    return false;
                }
                while (($line = fgets($file, 65536)) !== false) {
                    try {
                        $entry = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
                        $json = json_encode($entry['event'] ?? null, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
                        if (!is_string($entry['mac'] ?? null) || !hash_equals($this->crypto->index('security-event:'.$json), $entry['mac'])) {
                            return false;
                        }
                    } catch (\JsonException) {
                        return false;
                    }
                }
                if (!feof($file)) {
                    return false;
                }
            } finally {
                fclose($file);
            }
        }
        return true;
    }

    public function prune(): void
    {
        $cutoff = gmdate('Y-m-d', time() - 7776000);
        foreach (glob($this->directory.'/security-????-??-??.jsonl') ?: [] as $path) {
            if (preg_match('/^security-(\d{4}-\d{2}-\d{2})\.jsonl$/D', basename($path), $match) && $match[1] < $cutoff && !is_link($path)) {
                unlink($path);
            }
        }
    }
}

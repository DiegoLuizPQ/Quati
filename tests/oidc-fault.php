<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
require dirname(__DIR__).'/vendor/autoload.php';
// Synthetic fixtures only; no environment, keys or data from the actual installation are read.
$data = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$path = trim(file_get_contents(dirname(__DIR__).'/var/e2e/session-db-path.txt'));
$db = App\Service\DatabaseFactory::connect('sqlite:///'.$path);
$verifier = hash('sha256', $data['request']);
if ($data['action'] === 'expire') {
    $db->executeStatement('UPDATE sso_handoffs SET expires_at = ? WHERE request_verifier = ?', [time() - 1, $verifier]);
} elseif ($data['action'] === 'expire-session') {
    $db->executeStatement('UPDATE auth_sessions SET expires_at = ? WHERE verifier IN (SELECT session_verifier FROM sso_handoffs WHERE request_verifier = ?)', [time() - 1, $verifier]);
} elseif ($data['action'] === 'revoke') {
    $db->executeStatement('UPDATE auth_sessions SET revoked_at = ? WHERE verifier IN (SELECT session_verifier FROM sso_handoffs WHERE request_verifier = ?)', [time(), $verifier]);
} elseif ($data['action'] !== 'status') {
    throw new RuntimeException('Unknown synthetic fault.');
}
$row = $db->fetchAssociative('SELECT consumed_at FROM sso_handoffs WHERE request_verifier = ?', [$verifier]);
echo json_encode(['consumed' => $row && $row['consumed_at'] !== null], JSON_THROW_ON_ERROR);

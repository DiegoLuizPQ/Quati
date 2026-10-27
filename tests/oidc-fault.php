<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
require dirname(__DIR__).'/vendor/autoload.php';
// Synthetic fixtures only; no environment, keys or data from the actual installation are read.
$data = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
require __DIR__.'/innodb-fixture.php';
$db = continuityTestPdo('central');
$execute = static function (string $sql, array $args) use ($db): void {
    $q = $db->prepare($sql);
    $q->execute($args);
};
$verifier = hash('sha256', $data['request']);
if ($data['action'] === 'expire') {
    $execute('UPDATE sso_handoffs SET expires_at = ? WHERE request_verifier = ?', [time() - 1, $verifier]);
} elseif ($data['action'] === 'expire-session') {
    $execute('UPDATE auth_sessions SET expires_at = ? WHERE verifier IN (SELECT session_verifier FROM sso_handoffs WHERE request_verifier = ?)', [time() - 1, $verifier]);
} elseif ($data['action'] === 'revoke') {
    $execute('UPDATE auth_sessions SET revoked_at = ? WHERE verifier IN (SELECT session_verifier FROM sso_handoffs WHERE request_verifier = ?)', [time(), $verifier]);
} elseif ($data['action'] !== 'status') {
    throw new RuntimeException('Unknown synthetic fault.');
}
$q = $db->prepare('SELECT consumed_at FROM sso_handoffs WHERE request_verifier = ?');
$q->execute([$verifier]);
$row = $q->fetch(PDO::FETCH_ASSOC);
echo json_encode(['consumed' => $row && $row['consumed_at'] !== null], JSON_THROW_ON_ERROR);

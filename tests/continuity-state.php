<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
require dirname(__DIR__).'/oidc/vendor/autoload.php';
$d = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$db = new PDO('sqlite:'.trim(file_get_contents(__DIR__.'/../var/e2e/session-db-path.txt')));
$op = new PDO('sqlite:'.trim(file_get_contents(__DIR__.'/../var/e2e/op-db-path.txt')));
if (($d['action'] ?? '') === 'central-restore') {
    $db->exec('ALTER TABLE continuity_refresh_unavailable RENAME TO oidc_continuity_refresh');
    $d['action'] = 'inspect';
}
$q = $db->prepare('SELECT f.* FROM oidc_continuity_families f JOIN oidc_continuity_refresh r ON r.family_id=f.id WHERE r.verifier=?');
$q->execute([hash('sha256', $d['token'])]);
$f = $q->fetch(PDO::FETCH_ASSOC);
if (!$f) {
    throw new RuntimeException('synthetic_family_missing');
}
$action = $d['action'];
if ($action === 'revoked-bindings') {
    $q = $db->prepare('SELECT COUNT(*) FROM oidc_session_bindings b JOIN oidc_continuity_access a ON a.verifier=b.verifier WHERE a.family_id=? AND b.consumed_at IS NULL');
    $q->execute([$f['id']]);
    echo json_encode(['unrevoked_bindings' => (int)$q->fetchColumn()], JSON_THROW_ON_ERROR);
    exit;
}

if ($action === 'revoke') {
    $q = $db->prepare('UPDATE auth_sessions SET revoked_at=? WHERE verifier=?');
    $q->execute([time(),$f['session_verifier']]);
} elseif ($action === 'credentials') {
    $q = $db->prepare('UPDATE users SET security_version=security_version+1 WHERE id=?');
    $q->execute([$f['user_id']]);
} elseif (in_array($action, ['block','unblock'], true)) {
    $q = $db->prepare('UPDATE users SET status=? WHERE id=?');
    $q->execute([$action === 'block' ? 'blocked' : 'active',$f['user_id']]);
} elseif ($action === 'central-failure') {
    $db->exec('ALTER TABLE oidc_continuity_refresh RENAME TO continuity_refresh_unavailable');
    echo '{"ok":true}';
    exit;
} elseif ($action === 'native-failure') {
    $op->exec('ALTER TABLE oidc_refresh_token RENAME TO continuity_native_unavailable');
} elseif ($action === 'native-restore') {
    $op->exec('ALTER TABLE continuity_native_unavailable RENAME TO oidc_refresh_token');

}
$q = $db->prepare('SELECT last_seen,expires_at,revoked_at FROM auth_sessions WHERE verifier=?');
$q->execute([$f['session_verifier']]);
$s = $q->fetch(PDO::FETCH_ASSOC);
$q = $db->prepare('SELECT consumed_at,expires_at FROM oidc_continuity_refresh WHERE verifier=?');
$q->execute([hash('sha256', $d['token'])]);
$token = $q->fetch(PDO::FETCH_ASSOC);
echo json_encode(['session' => $s,'human_at' => (int)$f['human_at'],'absolute' => (int)$f['expires_at'],'revoked' => $f['revoked_at'] !== null,'token' => $token], JSON_THROW_ON_ERROR);

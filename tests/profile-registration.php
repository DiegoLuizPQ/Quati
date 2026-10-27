<?php

declare(strict_types=1);
require __DIR__.'/require-e2e.php';
// An intentionally over-permitted synthetic external registry proves the server policy is independent.
$db = new PDO(getenv('OIDC_DATABASE_DSN'), getenv('OIDC_DATABASE_USER') ?: null, getenv('OIDC_DATABASE_PASSWORD') ?: null);
$q = $db->prepare('UPDATE oidc_client SET scopes = ? WHERE id = ?');
$q->execute([json_encode(['openid','email','profile','goootech:cpf','goootech:avatar'], JSON_THROW_ON_ERROR), 'test-external']);

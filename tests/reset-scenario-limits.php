<?php

declare(strict_types=1);

require __DIR__.'/require-e2e.php';
$directory = realpath(dirname(__DIR__).'/var/e2e');
$database = trim(file_get_contents($directory.'/session-db-path.txt'));
if (!$directory || realpath(dirname($database)) !== $directory || !preg_match('/^db-[a-f0-9]+\\.sqlite$/', basename($database)) || !is_file($database)) {
    throw new RuntimeException('Banco sintético do cenário não encontrado.');
}
// Each browser scenario starts with fresh attempt budgets; never weaken production limits.
$db = new PDO('sqlite:'.$database);
$db->exec('DELETE FROM abuse_buckets');

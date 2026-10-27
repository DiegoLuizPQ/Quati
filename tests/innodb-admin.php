<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/innodb-fixture.php';
try {
    $c = innodbFixture();
    $action = $argv[1] ?? '';
    if ($action === 'bootstrap') {
        $p = innodbPdo('', true);
        foreach (['quati_test_portal', 'quati_test_oidc'] as $name) {
            $p->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_bin');
        }
        $p->exec("ALTER USER 'root'@'localhost' IDENTIFIED BY ".$p->quote($c['password']));
        echo '{"ready":true}';
    } elseif ($action === 'capture') {
        $p = innodbPdo();
        $row = $p->query('SHOW ENGINE INNODB STATUS')->fetch(PDO::FETCH_ASSOC);
        $text = $row['Status'] ?? '';
        if (!is_string($text) || !str_contains($text, 'INNODB MONITOR OUTPUT')) {
            throw new RuntimeException('innodb_status_unavailable');
        }
        // Preserve transaction/query/lock topology; never retain physical record payloads or SQL literals.
        $lines = [];
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^\s*\d+: (len |SQL )/', $line) || str_contains($line, 'hex ')) {
                continue;
            }
            if (str_contains($line, 'PHYSICAL RECORD:')) {
                $line = explode('PHYSICAL RECORD:', $line)[0].'[record values omitted]';
            }
            $lines[] = preg_replace("/'(?:''|[^'])*'/", "'[redacted]'", $line);
        }
        $safe = implode("\n", $lines);
        file_put_contents($c['directory'].'/innodb-status.txt', $safe);
        chmod($c['directory'].'/innodb-status.txt', 0600);
        $deadlocks = $p->query("SHOW GLOBAL STATUS LIKE 'Innodb_deadlocks'")->fetch(PDO::FETCH_NUM);
        $count = $deadlocks ? $deadlocks[1] : $p->query("SELECT COUNT FROM information_schema.INNODB_METRICS WHERE NAME = 'lock_deadlocks'")->fetchColumn();
        if (!is_numeric($count)) {
            throw new RuntimeException('deadlock_counter_unavailable');
        }
        try {
            $isolation = $p->query('SELECT @@transaction_isolation')->fetchColumn();
        } catch (PDOException) {
            $isolation = $p->query('SELECT @@tx_isolation')->fetchColumn();
        }
        $out = ['deadlocks' => (int)$count, 'version' => $p->getAttribute(PDO::ATTR_SERVER_VERSION), 'isolation' => $isolation, 'latest_deadlock_present' => str_contains($text, 'LATEST DETECTED DEADLOCK')];
        file_put_contents($c['directory'].'/summary.json', json_encode($out, JSON_THROW_ON_ERROR));
        chmod($c['directory'].'/summary.json', 0600);
        $indexes = [];
        foreach (['oidc_continuity_families', 'oidc_continuity_refresh', 'oidc_continuity_access', 'oidc_continuity_activity'] as $table) {
            $rows = $p->query('SHOW INDEX FROM quati_test_portal.'.$table)->fetchAll(PDO::FETCH_ASSOC);
            $indexes[$table] = array_map(static fn ($r) => array_intersect_key($r, array_flip(['Key_name', 'Seq_in_index', 'Column_name', 'Non_unique'])), $rows);
        }
        file_put_contents($c['directory'].'/indexes.json', json_encode($indexes, JSON_THROW_ON_ERROR));
        chmod($c['directory'].'/indexes.json', 0600);
        echo json_encode($out, JSON_THROW_ON_ERROR);
    } else {
        throw new RuntimeException('invalid_fixture_operation');
    }

} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['error' => 'innodb_fixture_failed', 'error_class' => get_class($e)], JSON_THROW_ON_ERROR)."\n");
    exit(1);
}

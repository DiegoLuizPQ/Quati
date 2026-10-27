<?php

declare(strict_types=1);

require __DIR__.'/require-e2e.php';
require __DIR__.'/innodb-fixture.php';
$db = continuityTestPdo('central');
// Reset only the authenticated synthetic fixture, never production budgets.
$db->exec('DELETE FROM abuse_buckets');

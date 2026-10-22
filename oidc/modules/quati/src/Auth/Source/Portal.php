<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati\Auth\Source;

use SimpleSAML\Auth\Source;

final class Portal extends Source
{
    public function authenticate(array &$state): void
    {
        $ctx = require dirname(__DIR__, 3).'/bootstrap.php';
        \SimpleSAML\Module\quati\Flow::start($state, \Symfony\Component\HttpFoundation\Request::createFromGlobals()->query->all(), 'source', $ctx);
    }
}

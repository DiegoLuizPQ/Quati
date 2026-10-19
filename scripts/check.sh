#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "$0")/.."
composer validate --strict
composer validate --working-dir=oidc --strict
composer audit
composer audit --working-dir=oidc
php bin/console lint:container
php bin/console lint:twig frontend/templates
vendor/bin/phpunit
npm ci --ignore-scripts
npm audit --audit-level=high
npm run build
npm test

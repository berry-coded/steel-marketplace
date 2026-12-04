#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
docker compose exec -T wordpress sh -c 'find /var/www/html/wp-content/plugins/steel-marketplace /tests -name "*.php" -exec php -l {} \;'
docker compose exec -T wordpress php /tests/account-policy-test.php
docker compose run --rm -T cli eval-file /tests/wordpress-smoke-test.php

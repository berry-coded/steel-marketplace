#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
docker compose exec -T wordpress bash -c 'set -e; while IFS= read -r -d "" file; do php -l "$file"; done < <(find /var/www/html/wp-content/plugins/steel-marketplace /tests -name "*.php" -print0)'
docker compose exec -T wordpress php /tests/account-policy-test.php
docker compose run --rm -T cli wp eval-file /tests/wordpress-smoke-test.php
docker compose run --rm -T cli wp eval-file /tests/http-flow-test.php

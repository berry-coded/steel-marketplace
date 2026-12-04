#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
docker compose exec -T wordpress bash -c 'set -e; while IFS= read -r -d "" file; do php -l "$file"; done < <(find /workspace/steel-marketplace /workspace/tests -name "*.php" -print0)'
docker compose exec -T wordpress php /workspace/tests/account-policy-test.php
docker compose run --rm -T cli wp eval-file /workspace/tests/wordpress-smoke-test.php
docker compose run --rm -T cli wp eval-file /workspace/tests/http-flow-test.php

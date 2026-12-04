#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
if [[ ! -f .env ]]; then
  steel_site_url='http://localhost:8080'
  if [[ -n "${CODESPACE_NAME:-}" ]]; then
    steel_site_url="https://${CODESPACE_NAME}-8080.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-app.github.dev}"
  fi
  {
    printf 'STEEL_DB_PASSWORD=%s\n' "$(openssl rand -hex 24)"
    printf 'STEEL_DB_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 24)"
    printf 'STEEL_SITE_URL=%s\n' "$steel_site_url"
  } > .env
fi
set -a
source .env
set +a
docker compose up -d --wait db wordpress
wp() { docker compose run --rm -T cli wp "$@"; }
for attempt in {1..30}; do
  if docker compose exec -T wordpress test -f /var/www/html/wp-config.php; then break; fi
  sleep 2
done
if ! wp core is-installed >/dev/null 2>&1; then
  steel_admin_password="$(openssl rand -hex 24)"
  wp core install --url="$STEEL_SITE_URL" --title='Steel Marketplace Development' \
    --admin_user=steel_admin --admin_password="$steel_admin_password" \
    --admin_email=admin@example.test --skip-email
  printf 'Site: %s\nUsername: steel_admin\nPassword: %s\n' "$STEEL_SITE_URL" "$steel_admin_password" > .dev-credentials
  unset steel_admin_password
fi
if ! wp plugin is-installed woocommerce; then
  wp plugin install woocommerce --activate
else
  wp plugin activate woocommerce
fi
wp plugin activate steel-marketplace
wp eval 'if (class_exists("WC_Install")) { WC_Install::create_pages(); }'
wp option update woocommerce_enable_myaccount_registration yes
wp option update woocommerce_allow_tracking no
wp option update blog_public 0
wp rewrite structure '/%postname%/' --hard
printf '\nDevelopment site ready: %s\nCredentials are stored only in .dev-credentials (ignored by Git).\n' "$STEEL_SITE_URL"

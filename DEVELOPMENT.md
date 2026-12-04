# Development environment

The GitHub repository is the shared source of truth. Work on branches, run tests, commit changes, and push them before switching environments. Files edited in a Codespace do not automatically update a separate Mac folder; committed changes must be pulled into each checkout. The Mac folder currently remains a source copy, not a Git clone.

## Start WordPress and WooCommerce

In the repository terminal of a Codespace with Docker available:

```sh
bash scripts/dev-up.sh
bash scripts/test.sh
```

The setup uses official WordPress (PHP 8.3), WP-CLI, and MariaDB 11.4 images. It installs WooCommerce from WordPress.org and activates this repository's plugin. Images track their named version tags and WooCommerce installs the current release on initial setup; record actual versions when validating a release. It uses volumes for database/site persistence and mounts plugin source directly into WordPress. Re-running setup preserves data and existing administrator credentials. No real email is sent: a development-only must-use plugin suppresses mail and WooCommerce tracking.

Open port **8080** from the Codespace's Ports tab. Keep its visibility **Private**. The generated `.env` uses this Codespace's HTTPS preview URL. It is not a production deployment. On a local Docker installation, use `http://localhost:8080` instead. If moving the environment to a different Codespace, update `STEEL_SITE_URL` in the ignored `.env` and rerun setup.

View the generated administrator login locally:

```sh
cat .dev-credentials
```

Do not commit or share `.env` or `.dev-credentials`. The administrator email is a non-deliverable test address. Test registration through **My Account**, and review seller applications through **Users → Steel suppliers**. New registrations can choose a password via WooCommerce settings for this email-disabled development site if needed; the setup does not create real buyer or seller accounts.

## Tests and lifecycle

`scripts/test.sh` lints PHP, runs the standalone account-policy checks, and runs WordPress/WooCommerce integration smoke checks. Smoke tests create temporary users and a draft product and remove only their own fixtures. They verify role permissions, supplier ownership, suspension, escaped profile markup, verification separation, named-lock support, and product metadata persistence. HTTP form submissions, concurrency stress, database-failure recovery, and browser flows require additional validation.

```sh
docker compose ps
docker compose logs --tail=100 wordpress
docker compose stop
```

Stopping preserves the database. Start it again with `bash scripts/dev-up.sh`. Do not use `docker compose down -v` unless intentionally discarding all development database/site data. Stopping the Codespace also stops its running services.

The ZIP under `dist/` is a local release artifact, not the live source, and is ignored by Git. The development-only files in `dev/`, `scripts/`, and this Compose environment are not part of the distributed WordPress plugin.

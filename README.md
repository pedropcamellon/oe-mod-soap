# SOAP Note Tools

SOAP Note Tools is an OpenEMR custom module. This issue establishes a reproducible development stack and a safe module-manager lifecycle; SOAP refinement and AI providers are not implemented here. Ollama support is added by issue #2.

## Supported versions

- OpenEMR 8.x, minimum 8.0.0.
- PHP `>=8.2 <9.0`, matching the OpenEMR 8.0.0 Composer requirement. OpenEMR 8.6.0 requires PHP `>=8.4.0`; its pinned image currently runs PHP 8.5.13.
- Docker development uses `openemr/openemr:8.6.0`.

The module is installed at `interface/modules/custom_modules/oe-mod-soap`.

## Prerequisites and setup

Install Docker with the Compose v2 plugin, then from this repository:

```sh
docker compose up -d
docker compose ps
curl -k -L https://localhost:9310/interface/login/login.php
```

The default HTTP and HTTPS ports are `8310` and `9310`. Set `OPENEMR_HTTP_PORT` and `OPENEMR_HTTPS_PORT` in an ignored local `.env` file to override them. The default local-only credentials are OpenEMR `admin` / `pass`, and MariaDB `root` / `root` plus `openemr` / `openemr`. Set credential environment variables or local `.env` values to change them; never commit `.env`.

Compose installs Composer dependencies, waits for MariaDB, then copies the read-only checkout into a tag-specific module runtime volume because OpenEMR locks its module tree during setup. The `.env` file and Git metadata are excluded from that copy. MariaDB is private to the Compose network; a development-only MariaDB client option disables SSL because this local database has no TLS certificates. Do not reuse these local settings in production. Database, sites, logs, Composer cache, and module runtime volumes include the OpenEMR tag, so changing `OPENEMR_TAG` keeps data isolated. Only use synthetic data.

To stop the stack without deleting data:

```sh
docker compose down
```

`docker compose down -v` deletes this Compose project's persistent volumes. Use it only when you intentionally want to reset the synthetic development environment.

## Manage Modules installation and lifecycle

1. Sign in at [https://localhost:9310](https://localhost:9310) as `admin`.
2. Open **Modules > Manage Modules**. OpenEMR discovers the module directory; if it is not listed, use the page's **Register** action for `oe-mod-soap`.
3. Select **Install** for **SOAP Note Tools**. This creates its `mod_soap_settings` table and the `soap_tools / soap_note_refine` ACL object.
4. Select **Enable**. The module bootstrap loads; this development skeleton has no user-facing SOAP workflow yet.
5. Select **Disable** to turn the module off. Disable does not delete module settings or other module data, and does not affect normal OpenEMR operation.
6. Select **Unregister** to remove the module from OpenEMR's registered-module list. The module removes its ACL section but deliberately retains its module-owned tables and rows.

Install and SQL-upgrade operations use idempotent `CREATE TABLE IF NOT EXISTS` and a unique-key upsert. ACL setup checks OpenEMR's GACL APIs for an existing section and object before adding them. OpenEMR's installer executes `table.sql`; its SQL upgrade path processes versioned files under `sql/`. The `1_0_0-to-1_0_1_upgrade.sql` migration uses the same repeatable schema and seed operations.

### Data retention and explicit deletion

Unregistering retains all module tables by default. This is intentional: future module-owned tables may contain sensitive clinical material, and removal must not silently erase it. Before any destructive cleanup, take a verified backup and obtain the appropriate explicit retention/deletion approval. After confirming the exact module-owned tables, an administrator can explicitly delete this initial settings table with:

```sql
DROP TABLE IF EXISTS mod_soap_settings;
```

Do not drop or modify OpenEMR core tables as part of module cleanup.

## Tests and checks

Install test tools with the same Composer container used by Compose:

```sh
docker compose run --rm composer
```

Run PHPUnit:

```sh
docker compose run --rm --entrypoint sh composer -c './vendor/bin/phpunit --configuration phpunit.xml'
```

Run PHPStan:

```sh
docker compose run --rm --entrypoint sh composer -c './vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=512M'
```

Lint all module PHP files:

```sh
docker compose run --rm --entrypoint sh composer -c 'find . -type d \( -name vendor -o -name .git \) -prune -o -type f -name "*.php" -print0 | xargs -0 -n1 php -l'
```

Run the end-to-end lifecycle check against the running stack:

```sh
./tests/smoke/lifecycle.sh
```

The smoke check uses only synthetic module state. It invokes OpenEMR's `InstModuleTable` registration, SQL installation, enable/disable, and unregister methods and the module-manager listener callbacks directly from CLI to avoid browser session and CSRF setup. It repeats installation, executes the module bootstrap while enabled, verifies module/settings/ACL state, and checks that OpenEMR still serves its login page while enabled and disabled.

## License

This project is licensed under the GNU General Public License, version 3. See [LICENSE](LICENSE).

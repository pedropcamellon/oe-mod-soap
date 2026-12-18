# SOAP Note Tools

SOAP Note Tools is an OpenEMR custom module that turns a clinician's quick shorthand (or a pasted transcript) into a cleaner SOAP draft. It uses an OpenAI-compatible provider. The development default is a local Ollama model, and an offline mock provider is available for tests.

This is a proof of concept. Use only synthetic data.

![SOAP note refinement example showing the input and output of the SOAP note refinement process](20261218_soap_note_refinement_example.png)

## What it does

The module adds a quick-input panel at the top of OpenEMR's SOAP form:

1. The clinician types shorthand or pastes a transcript, then selects **Generate draft**.
2. Only that input text is sent to the configured provider (maximum 10,000 characters). The four SOAP fields are not sent.
3. The provider returns four validated JSON sections: Subjective, Objective, Assessment, and Plan. A section with no facts in the input stays empty.
4. What happens next depends on the note:
   - **All four SOAP fields are empty when submitted and still empty when the response arrives:** the draft fills the four fields.
   - **Any field has text at either point:** a read-only "AI-refined version" box shows the labeled draft (`Subjective: …`, `Objective: …`, `Assessment: …`, `Plan: …`, separated by blank lines). The fields are not changed; the clinician copies what they want.
5. Nothing is saved automatically. The clinician reviews the draft and uses OpenEMR's normal **Save**.

Failures show a fixed message and a reference id that matches a server log entry. They never show provider responses, URLs, or secrets.

OpenEMR core files are not changed. Apart from OpenEMR's normal module-manager and AI-global lifecycle operations, the module does not write to OpenEMR core tables or save note/encounter content. Its own lifecycle state is in `mod_soap_settings`. The module adds its scripts to the SOAP form through OpenEMR's `ScriptFilterEvent`, and the panel markup is a Twig template (`templates/soap-draft-panel.html.twig`). For the high-level implementation flows, see [How it works](docs/DESIGN.md).

## How access works

- Draft requests require a signed-in session, a valid CSRF token, the module ACL, the SOAP form ACL, and access to the session's current patient and encounter.
- The module follows native SOAP form session context and adds no therapy-group rules. It does not work around the core multi-window context gap.
- See [Access checks](docs/DESIGN.md#access-checks) for the exact check order and implementation.

> [!WARNING]
> The default `qwen2.5:0.5b` model is chosen to make development fast, not for quality. It can change, drop, or invent facts, and can put facts in the wrong section. Always review the draft. Model selection and evaluation are tracked in issue #6.

## Supported versions

- OpenEMR 8.x, minimum 8.6.0. Docker development uses `openemr/openemr:8.6.0`.
- PHP `>=8.4 <9.0`, matching OpenEMR 8.6.0; its image runs PHP 8.5.

The module is installed at `interface/modules/custom_modules/oe-mod-soap`.

## Quick start

Install Docker with the Compose v2 plugin, then from this repository:

```sh
docker compose up -d
docker compose exec ollama ollama pull qwen2.5:0.5b
```

- OpenEMR: http://localhost:8310 or https://localhost:9310, user `admin`, password `pass`.
- MariaDB: `root` / `root` and `openemr` / `openemr`, private to the Compose network.
- Override ports with `OPENEMR_HTTP_PORT` and `OPENEMR_HTTPS_PORT`, and credentials with their environment variables, in an ignored local `.env` file. Never commit `.env`.

Then install the module (see [Install and lifecycle](#install-and-lifecycle)), open a patient encounter, and add or open a SOAP form.

Stop the stack with `docker compose down`. `docker compose down -v` also deletes this project's volumes; use it only to reset the synthetic environment.

How the stack works:

- Compose installs Composer dependencies, waits for MariaDB, then copies the read-only checkout into a module runtime volume, because OpenEMR locks its module tree during setup. `.env` and Git metadata are not copied.
- Code changes reach OpenEMR on restart: `docker compose restart openemr`.
- Volume names include the OpenEMR tag, so changing `OPENEMR_TAG` keeps data separate.
- The MariaDB client disables SSL because this local database has no certificates. Do not reuse these settings in production.

## Configuration

Settings are in **Administration > Config > SOAP Refinement**:

- Provider: `openai_compatible` (default) or `mock`.
- Base URL: `http://ollama:11434/v1`.
- Model: `qwen2.5:0.5b`.
- API key: optional, stored encrypted.
- Timeout: 60 seconds.
- Allow remote endpoints: off.

Admins can check the settings from **Admin > SOAP AI settings** with the **Test connection** button.

Set the provider to `mock` to work without a network. It deterministically keeps the trimmed input in Subjective, collapsing runs of spaces and tabs while preserving line breaks, and fills the other sections with fixed placeholders: `Mock objective.`, `Mock assessment.`, and `Mock plan.` The mock does not parse section labels or generate clinical facts.

An operator may set the non-empty process environment variable `OE_MOD_SOAP_AI_PROVIDER` to override the stored provider. This is server-controlled configuration, not a request parameter; it is intended mainly for tests and CI.

### Endpoint guard

- Endpoints must resolve to loopback, private (RFC 1918), IPv6 unique-local, or link-local addresses unless an admin allows remote endpoints.
- Hosts that do not resolve are always rejected; every resolved address is checked.
- Redirects are disabled, and DNS answers are pinned to the checked addresses when cURL is available.
- Invalid settings and blocked endpoints fail before any request is sent.

## Privacy and logging

- The default destination is local Ollama on the Compose network.
- Remote endpoints are for synthetic text only until the service, BAA, access, retention, and data flow are reviewed.
- Prompt/note text, model responses, URLs, and API keys are never logged. A failure logs only a reference id, provider id, error code, HTTP status, exception class, and latency.
- Keep Ollama request logging (`OLLAMA_DEBUG_LOG_REQUESTS`) off.
- Known limitation: OpenEMR's Config page puts decrypted encrypted settings in its HTML (admins only). A production UI should use a secret field that stays blank and is replaced only on save.

## Command-line checks

Run the CLI as `apache` inside the OpenEMR container:

```sh
docker compose exec --user apache openemr php /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/oe-mod-soap/bin/ai-check.php
docker compose exec --user apache openemr php /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/oe-mod-soap/bin/ai-check.php --refine-sample
./tests/smoke/ai.sh
```

- The first command checks that the endpoint is reachable and the model is available. It does not check clinical accuracy.
- `--refine-sample` refines a built-in synthetic note and reports only success, output length, and latency. It never prints the model response.
- `tests/smoke/ai.sh` runs both against Ollama.
- A failed check prints a fixed message and a reference id, never the API key or URL.

## Install and lifecycle

1. Sign in as `admin`.
2. Open **Modules > Manage Modules**. If **SOAP Note Tools** is not listed, select **Register** for `oe-mod-soap`.
3. Select **Install**. This creates the `mod_soap_settings` table and the `soap_tools / soap_note_refine` ACL object.
4. Select **Enable**. The module adds **SOAP Refinement** to **Administration > Config**, **SOAP AI settings** to the Admin menu, and the panel to the SOAP form.
5. **Disable** turns the module off without deleting settings or data.
6. **Unregister** removes the module from OpenEMR's list, its ACL section, and its `oe_mod_soap_ai_*` settings. The `mod_soap_settings` table and any other module-owned tables stay.

Install and upgrade SQL is safe to repeat (`CREATE TABLE IF NOT EXISTS` and a unique-key upsert). ACL setup checks for an existing section and object before adding them. OpenEMR runs `table.sql` on install and versioned files under `sql/` on upgrade.

### Data retention

Unregistering keeps all module-owned tables on purpose: later tables may hold clinical material, and removing the module must not silently erase it. To delete the data, take a verified backup, get approval, confirm the exact tables, then run:

```sql
DROP TABLE IF EXISTS mod_soap_settings;
```

Never drop or change OpenEMR core tables as part of module cleanup.

## Tests

Quick reference:

- PHPUnit: `vendor/bin/phpunit`
- PHPStan: `vendor/bin/phpstan analyse --no-progress --memory-limit=512M`
- Integration suite: `./tests/Integration/run.sh`
- End-to-end headless: `./tests/e2e/run.sh`
- End-to-end headed: `./tests/e2e/run.sh --headed` (`PW_SLOW_MO=250` is optional)

### CI

The Playwright E2E job waits for maintainer approval in the `e2e` environment. To approve it, open the PR's **Checks** tab, select **Review deployments**, then **Approve**. After pushing changes, use **Re-run jobs** in the PR checks to run it again.

Install test tools with the Compose Composer container:

```sh
docker compose run --rm composer
```

PHPUnit (offline; HTTP is mocked with Guzzle's `MockHandler`):

```sh
docker compose run --rm --entrypoint sh composer -c './vendor/bin/phpunit --configuration phpunit.xml'
```

PHPStan:

```sh
docker compose run --rm --entrypoint sh composer -c './vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=512M'
```

PHP lint:

```sh
docker compose run --rm --entrypoint sh composer -c 'find . -type d \( -name vendor -o -name .git \) -prune -o -type f -name "*.php" -print0 | xargs -0 -n1 php -l'
```

Lifecycle smoke test against the running stack:

```sh
./tests/smoke/lifecycle.sh
```

The lifecycle test uses only synthetic module state. It calls OpenEMR's module install, enable, disable, and unregister methods from the CLI, so it needs no browser session. It checks module, settings, and ACL state, that AI settings are removed, and that OpenEMR still serves its login page. It unregisters the module, so register and install it again afterwards.

### Integration tests

Run the integration suite with:

```sh
./tests/Integration/run.sh
```

The wrapper requires Docker Compose v2.24.4 or later. It starts a separate `oe-mod-soap-it` Compose project on port 8311, with its own database and volumes, installs and enables the module, seeds synthetic fixtures, then runs the HTTP tests with the offline `mock` provider. It does not use or alter the development stack. The stack stays up for quick reruns; pass `--down` to remove its containers and network after the run. The wrapper treats skipped tests as failures. For the high-sensitivity case, the test briefly grants user A access to open that encounter through OpenEMR's normal encounter page, then revokes the grant before posting to the draft endpoint.

Guzzle is a dev dependency for tests. At runtime the module uses OpenEMR's own autoloader and Guzzle, and does not load its own `vendor/`.

### End-to-end test

The Playwright tests verify that SOAP Note Tools is active in OpenEMR's Module Manager and edit an existing SOAP note opened from Visit History, using the real local Ollama `qwen2.5:0.5b` model. They run on their own OpenEMR 8.6.0 stack on ports 8312/9312, separate from the development and integration stacks. Install Chromium once with `npx playwright install chromium`.

## License

This project is licensed under the GNU General Public License, version 3. See [LICENSE](LICENSE).

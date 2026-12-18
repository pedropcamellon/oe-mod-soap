# Contributor guide

- Keep changes focused on the active issue. SOAP refinement, AI providers, and audit storage are separate work.
- Use the Docker Compose OpenEMR 8.x stack and the documented Composer-container commands for tests and analysis.
- Test lifecycle changes with the synthetic-data smoke script. Do not use real patient data.
- Never put patient note text, credentials, or other sensitive values in logs, fixtures, screenshots, or commits.
- Keep all module-owned tables under the `mod_soap_` prefix. Do not change OpenEMR core tables.
- Unregistering the module may remove its own OpenEMR configuration settings, including AI globals. Deleting module-owned clinical or audit data requires a separate review and explicit approval; those records remain governed by issue #4.

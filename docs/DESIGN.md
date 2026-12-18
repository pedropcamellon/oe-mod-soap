# Design notes

## Implemented scope

- Provide a reproducible OpenEMR 8.x development stack and standard Modules > Manage Modules installation path.
- Store minimal module lifecycle state in `mod_soap_settings`; register one ACL section/object (`soap_tools / soap_note_refine`) without granting new role permissions.
- Provide local Ollama as the default OpenAI-compatible endpoint, a provider contract, safe typed failures, and deterministic offline mock provider.
- The SOAP form's top quick-input panel accepts shorthand or transcript. **Generate draft** sends only this text (maximum 10,000 characters), not the four structured fields. With all fields empty at click time, it places the four returned JSON sections into the fields; if any field has text, it shows a read-only labeled draft and leaves the fields unchanged. Nothing is saved automatically.
- The OpenAI-compatible provider validates JSON keys and string values for subjective, objective, assessment, and plan; the mock deterministically puts normalized input in subjective. Non-empty sections are returned as labeled text.
- Remote endpoints are synthetic-text-only until reviewed. The default `qwen2.5:0.5b` can change or omit facts; connection checks confirm availability only, not clinical accuracy. Model selection and evaluation are deferred to issue #6.
- Register AI settings in Administration > Config; validate endpoints and reject non-local addresses unless remote use is explicitly allowed.
- Keep install and SQL-upgrade operations repeatable. OpenEMR runs `table.sql` for custom module installation and uses versioned files in `sql/` for upgrades.
- Disablement performs no destructive work. Unregister removes this module's ACL section and AI configuration globals but retains module-owned tables.
- Explicit deletion of clinical or audit data requires a deliberate administrator action after a verified backup and retention review. The initial lifecycle table is `mod_soap_settings`.
- Do not write to OpenEMR core tables except for normal module-manager and AI-global lifecycle operations.
- Use synthetic data only. Note text and credentials are not written to ordinary logs; do not log prompts, responses, or endpoint URLs.

## Access and patient context

- Target OpenEMR 8.6.0. Trust the session patient and encounter as the native SOAP form does; check sign-in, CSRF on draft POSTs, module ACL `soap_tools / soap_note_refine`, SOAP form ACL `aclCheckForm('soap')`, then require both session IDs and call core `EncounterSensitivityGuard::mayOpen(pid, encounter)`. Core also denies an encounter that does not belong to the patient.
- Add no request-bound patient/encounter/form IDs, panel stamp, JavaScript patient cross-check, runtime API-existence checks, or module therapy-group rules. Do not work around the core page/window context gap described in [openemr/openemr#16013](https://github.com/openemr/openemr/issues/16013); track it upstream.
- Form ownership checks belong to issue #5, where stored notes are read. The module ACL is checked on every action; installation grants no roles and administrators grant access.

## Later design questions

- Which local model and evaluation workflow preserve every fact in clinician-written SOAP drafts?
- How should suggestions and clinician decisions be audited without putting note text in ordinary logs?
- How can a suggestion be applied to the unsaved native SOAP form while retaining OpenEMR's native save, authorship, and ACL behavior?
- Is read-only FHIR `DocumentReference` exposure useful, and how should it avoid conflicts with core routes?
- Which route, stable-identifier, and LOINC type approaches should be reviewed with OpenEMR maintainers?
- Should this module be retired if equivalent functionality is added to core?
- Replace the admin-only decrypted API-key display with a blank-on-save secret field before production use.
- If cURL is unavailable in the runtime PHP build, add an equivalent mechanism to pin the checked DNS answers before HTTP requests.

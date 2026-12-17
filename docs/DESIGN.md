# Design notes

## Scope for issue #1

- Provide a reproducible OpenEMR 8.x development stack and a standard Modules > Manage Modules installation path.
- Store only minimal module-owned lifecycle state in `mod_soap_settings`; register one ACL section/object (`soap_tools / soap_note_refine`) without granting any new role permissions.
- Keep install and SQL-upgrade operations repeatable. OpenEMR runs `table.sql` for custom module installation and uses versioned files in `sql/` for upgrades.
- Disablement performs no destructive work. Unregister removes this module's ACL section but retains every module-owned table and row.
- Explicit deletion requires a deliberate administrator action after a verified backup and retention review. The current initial table is `mod_soap_settings`.
- Do not write to OpenEMR core tables except for normal OpenEMR module-manager operations.
- Use synthetic data only. Do not log note text, credentials, or other sensitive values.

SOAP refinement, hosted-model configuration, Ollama integration, and audit storage are out of scope for issue #1.

## Later design questions

- Which local model and evaluation workflow preserve every fact in clinician-written SOAP drafts?
- How should suggestions and clinician decisions be audited without putting note text in ordinary logs?
- How can a suggestion be applied to the unsaved native SOAP form while retaining OpenEMR's native save, authorship, and ACL behavior?
- Is read-only FHIR `DocumentReference` exposure useful, and how should it avoid conflicts with core routes?
- Which route, stable-identifier, authorization, sensitivity, and LOINC type approaches should be reviewed with OpenEMR maintainers?
- Should this module be retired if equivalent functionality is added to core?

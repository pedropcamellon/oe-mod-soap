## Testing

- PHP unit tests cover non-access logic, including provider, settings, lifecycle, and controller behavior. JavaScript formatting and placement rules are covered by `tests/js/soap-draft-format.test.js`.
- Access checks are tested only by the HTTP integration suite, `tests/Integration/SoapDraftAccessHttpTest.php`.
- HTTP integration checks that the native SOAP form loads all four module scripts.
- HTTP integration saves a mocked draft through the native SOAP form and confirms the other synthetic patient is unchanged.
- HTTP integration switches encounters in one session and confirms the draft is saved only for the current patient.
- HTTP integration checks that draft input is absent from OpenEMR audit tables and container logs before saving.
- HTTP integration verifies generating a draft does not create SOAP note or encounter-form rows.
- Integration setup and teardown remove SOAP rows for synthetic patients so the suite can be rerun.
- Run `tests/Integration/run.sh` to exercise that suite on its isolated `oe-mod-soap-it` Compose stack with synthetic fixtures and the offline mock provider.
- The single Playwright end-to-end test edits an existing SOAP note opened from Visit History with the real local model; cross-patient and log-leak checks remain at the HTTP level.

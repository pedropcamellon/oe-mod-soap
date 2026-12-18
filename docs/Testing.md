## Testing

- PHP unit tests cover non-access logic, including provider, settings, lifecycle, and controller behavior. JavaScript formatting and placement rules are covered by `tests/js/soap-draft-format.test.js`.
- Access checks are tested only by the HTTP integration suite, `tests/Integration/SoapDraftAccessHttpTest.php`.
- HTTP integration checks that the native SOAP form loads all four module scripts.
- HTTP integration saves a mocked draft through the native SOAP form and confirms the other synthetic patient is unchanged.
- HTTP integration switches encounters in one session and confirms the draft is saved only for the current patient.
- HTTP integration checks that draft input is absent from OpenEMR audit tables and container logs before saving.
- HTTP integration verifies generating a draft does not create SOAP note or encounter-form rows.
- Integration setup and teardown remove SOAP rows for synthetic patients so the suite can be rerun.
- `tests/js/soap-draft.test.js` loads the module's real scripts into a jsdom copy of the native SOAP form with `fetch` mocked, and checks that Generate fills S/O/A/P, never submits the form, and leaves fields unchanged on error. jsdom was chosen over a Playwright browser test because the server side is already covered over HTTP; the only browser step left is the DOM wiring, which jsdom tests in about a second without a browser or OpenEMR's fragile iframe selectors. Not covered: the scripts running inside OpenEMR's real frames (`top.restoreSession()`).
- Run `tests/Integration/run.sh` to exercise that suite on its isolated `oe-mod-soap-it` Compose stack with synthetic fixtures and the offline mock provider.

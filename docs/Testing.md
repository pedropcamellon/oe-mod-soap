## Testing

- PHP unit tests cover non-access logic, including provider, settings, lifecycle, and controller behavior. JavaScript formatting and placement rules are covered by `tests/js/soap-draft-format.test.js`.
- Access checks are tested only by the HTTP integration suite, `tests/Integration/SoapDraftAccessHttpTest.php`.
- Run `tests/Integration/run.sh` to exercise that suite on its isolated `oe-mod-soap-it` Compose stack with synthetic fixtures and the offline mock provider.

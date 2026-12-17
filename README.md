# SOAP Note Tools

## Purpose

SOAP Note Tools is an OpenEMR custom module for provider-side SOAP note tools. The first candidate feature is interim, read-only FHIR `DocumentReference` exposure of SOAP notes, pending maintainer consultation.

This module is separate from the SOAP Assist SMART app repository, `oe-soap-assist`.

## Status and scope

- Status: planning / skeleton only.
- Target: OpenEMR 8.x; the local test environment is OpenEMR 8.6.0.
- The patient portal is out of scope.
- No routes, SOAP queries, or AI features are implemented.

## Installation

These are placeholder steps for the future module:

1. Copy the module to `interface/modules/custom_modules/oe-mod-soap`.
2. In OpenEMR, open **Modules > Manage Modules**.
3. Register, install, and enable **SOAP Note Tools**.

## License

This project is licensed under the GNU General Public License, version 3. See [LICENSE](LICENSE).

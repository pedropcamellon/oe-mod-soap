# SOAP Note Tools

## Purpose

SOAP Note Tools is an OpenEMR custom module that helps providers refine SOAP notes with an AI model. The main goal is local first: send the clinician's draft to a model running on the clinic's own hardware (an OpenAI-compatible endpoint such as Ollama or vLLM), so note text stays local. The module suggests a clearer version; the clinician reviews it, applies it and saves through the native SOAP form.

Example (synthetic, not clinical advice):

- Original: "pt says knee hurts for 2 weeks worse walking. no trauma. swelling sometimes. taking ibuprofen."
- Refined: "The patient reports two weeks of knee pain, worsened by walking. They deny preceding trauma and report intermittent swelling. They report taking ibuprofen."

Hosted AI providers are out of scope until a provider, BAA and data-flow review are complete. Read-only FHIR `DocumentReference` exposure of SOAP notes is a later candidate, pending maintainer consultation.

This module is separate from the SOAP Assist SMART app repository, `oe-soap-assist`.

## Status and scope

- Status: planning / skeleton only.
- Target: OpenEMR 8.x; the local test environment is OpenEMR 8.6.0.
- The patient portal is out of scope.
- No routes, SOAP queries, or AI features are implemented yet.
- The module never adds facts, diagnoses or billing codes; every suggestion needs clinician review before saving.

## Installation

These are placeholder steps for the future module:

1. Copy the module to `interface/modules/custom_modules/oe-mod-soap`.
2. In OpenEMR, open **Modules > Manage Modules**.
3. Register, install, and enable **SOAP Note Tools**.

## License

This project is licensed under the GNU General Public License, version 3. See [LICENSE](LICENSE).

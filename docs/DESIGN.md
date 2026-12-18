# How it works

This page maps the module's main lifecycle, draft, access, provider, and test flows.

## Module lifecycle

```mermaid
flowchart
  M[Module Manager] -->|Register| R[Registered]
  R -->|Install| I["table.sql + ModuleManagerListener"]
  I --> L["ModuleLifecycle::install"]
  L --> S["mod_soap_settings + ACL"]
  S --> E[Enabled]
  E -->|Disable| D[Disabled]
  D -->|Enable| E
  E -->|Unregister| U["Remove AI globals + ACL"]
  U --> K["Keep module-owned tables"]
  E -->|Upgrade| Q["Versioned sql/ files + upgrade_sql"]
  Q --> L
```

- `ModuleManagerListener.php` maps OpenEMR module actions to `src/Lifecycle/ModuleLifecycle.php`. OpenEMR applies `table.sql` on install and versioned files under `sql/` on upgrade.
- Install and upgrade ensure `mod_soap_settings` and the `soap_tools / soap_note_refine` ACL object; `acl/acl_setup.php` creates the section and object without granting roles.
- Enable and disable do not change module data. Unregister removes the module's AI configuration globals and ACL section, but leaves module-owned tables intact.

## Draft flow

```mermaid
sequenceDiagram
  participant B as SOAP form browser
  participant S as Bootstrap / ScriptFilterEvent
  participant P as draft-panel.php
  participant D as draft.php
  participant F as ProviderFactory
  participant A as Provider
  S-->>B: Inject four classic scripts on view_form.php or load_form.php
  B->>P: GET panel
  P-->>B: Twig panel with CSRF token and draft URL
  B->>D: POST input_text and csrf_token_form
  D->>F: Create provider and refine input
  F->>A: Refine shorthand or transcript
  A-->>D: Four validated SOAP sections
  D-->>B: JSON sections and labeled draft
  B->>B: Fill empty fields or show read-only draft
```

- `src/Bootstrap.php` listens for the script-filter event and adds `soap-draft-format.js`, `soap-draft-api.js`, `soap-draft-dom.js`, and `soap-draft.js` to the SOAP form pages.
- `public/draft-panel.php` uses `DraftPanelController` to check the session and access, then renders `templates/soap-draft-panel.html.twig`. `public/draft.php` passes the POST to `DraftController`.
- `DraftController` sends only the input text (up to 10,000 characters) to the provider and returns four JSON sections plus their labeled form. The browser fills fields only if all were empty both when submitted and when the response arrives; otherwise, it shows the read-only draft. Nothing is saved automatically.

## Access checks

```mermaid
sequenceDiagram
  participant B as SOAP form browser
  participant D as public/draft.php
  participant C as DraftController
  participant G as SoapAccessGuard
  participant O as EncounterSensitivityGuard
  B->>D: POST input_text and csrf_token_form
  D->>C: Handle request
  C->>C: Signed-in session?
  C->>C: CSRF valid?
  C->>G: Check access
  G->>G: Module ACL: soap_tools / soap_note_refine
  G->>G: SOAP form ACL: aclCheckForm('soap')
  G->>G: Session patient ID and encounter ID present?
  G->>O: mayOpen(pid, encounter)
  O-->>G: Allow or deny
  G-->>C: Access decision
  C-->>B: Continue or generic access denial
```

- The order is signed-in session, CSRF, module ACL, SOAP form ACL, session patient and encounter, then core `EncounterSensitivityGuard::mayOpen(pid, encounter)`. The core guard also checks that the encounter belongs to the patient.
- `public/draft.php`, `src/Controller/DraftController.php`, and `src/Access/SoapAccessGuard.php` implement this path. Like native forms, the module trusts the session's current patient and encounter rather than accepting request-bound context.
- The module adds no patient/form IDs, panel stamp, JavaScript patient cross-check, runtime API-existence checks, or therapy-group rules. It does not work around the core page/window context gap in [openemr/openemr#16013](https://github.com/openemr/openemr/issues/16013). Form ownership checks belong with stored-note reads in issue #5.

## Provider and settings

```mermaid
flowchart LR
  C["Administration > Config globals"] --> L["SettingsLoader"]
  E["OE_MOD_SOAP_AI_PROVIDER environment override"] --> L
  L --> F["ProviderFactory"]
  F -->|mock| M[MockProvider]
  F -->|openai_compatible| O[OpenAICompatibleProvider]
  O --> G["LocalEndpointGuard"]
  G --> H["GuardedEndpoint: checked DNS answers"]
  H --> R["HTTP request; redirects disabled"]
  O --> X["ErrorReporter"]
  X --> U["Generic message + reference ID"]
```

- `Bootstrap::registerAISettings()` defines the globals; `SettingsLoader` reads them and accepts the non-empty `OE_MOD_SOAP_AI_PROVIDER` override. `ProviderFactory` selects `MockProvider` or `OpenAICompatibleProvider`.
- Both providers implement `RefinementProviderInterface`; the OpenAI-compatible provider validates settings and response sections. `LocalEndpointGuard` checks all resolved addresses against the local/private policy; `GuardedEndpoint` carries the checked addresses for cURL pinning when available.
- `ErrorReporter` turns failures into typed error codes and logs only reference/provider/error metadata, HTTP status, exception class, and latency. The user receives a generic message and reference ID, not provider responses, URLs, or secrets.

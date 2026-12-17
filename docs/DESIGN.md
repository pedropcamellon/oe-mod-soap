# Design questions

## Main goal: local-first refinement

- Which local model (7–8B class on Ollama or vLLM) keeps every fact in the clinician's draft while improving clarity?
- How should fact checks flag dropped or invented content (for example, a lost negation such as "no trauma")?
- How are the suggestion and the clinician's final text recorded for audit without writing note text to ordinary logs?
- How does the clinician apply a suggestion to the unsaved native SOAP form, keeping native save, authorship and ACLs?

## Later candidate: read-only FHIR exposure

- Is interim, read-only FHIR `DocumentReference` exposure of SOAP notes worth pursuing, or should it wait for core support?

## Event and route approach

- How should a route be registered? Consider REST API route events, as suggested by Mandar in the forum; confirm the approach with maintainers.

## Stable identifiers

- How can stable identifiers be provided without changing core tables?

## Authorization

- Which FHIR scopes are required?
- Should access use the `encounters` or `notes` ACL?
- How should encounter sensitivity affect access?

## CapabilityStatement

- How should the module advertise its supported capability?

## Core route conflict

- How should the module avoid conflicts with core `/fhir/DocumentReference`?

## LOINC type

- Which LOINC document type, if any, should identify SOAP notes?

## Retirement

- Should the interim module be retired when equivalent support ships in core?

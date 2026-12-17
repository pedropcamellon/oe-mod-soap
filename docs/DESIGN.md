# Design questions

## Candidate features

- Is interim, read-only FHIR `DocumentReference` exposure of SOAP notes the first feature to pursue?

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

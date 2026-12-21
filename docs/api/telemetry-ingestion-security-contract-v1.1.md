# Telemetry Ingestion Contract v1.2

> **Authority:** [NADI Technical Decision v1.0](../NADI-TECHNICAL-DECISION-v1.0.md). This document records the simplified ingestion contract. Any earlier grant/signature/bearer-credential requirements are superseded.

## Endpoint and envelope

- Endpoint: `POST /api/v1/nadi/agent/telemetry/batches`.
- Agent Core and NADI Laravel Agent are independent telemetry producers and each sends directly to Central.
- Each request identifies its registered producer using its public `agent_instance_id`. This value is an identifier, not a secret or bearer credential.
- The envelope contains `protocol_version`, `batch_id`, `agent_instance_id`, `sent_at`, and `records`.
- Each record contains `record_id`, `stream`, `sequence`, `observed_at`, `collected_at`, optional `application_id`, optional `metric_set`, and `data`.
- Enrollment accepts optional `agent.core_installed` (boolean). It defaults to `true` for existing Agent Core installations. Laravel-only enrollment sets it to `false`; Central keeps the server/application association without marking an Agent Core runtime as installed.
- The enrollment `applications` list may be empty or omitted for Agent Core-only installations. Laravel Agent-only installations submit their application registration with `agent.core_installed: false`.

## Authorization

Central accepts a record only when:

1. The referenced server registration exists so Central can associate the application with its host.
2. The record's stream and scope are recognized.
3. For host-scoped records, Agent Core must be installed, approved, and active.
4. For application-scoped records, the application belongs to the registered server association and its own registration is approved, activation is active, monitoring is active, and it is not suspended.
5. Application-scoped telemetry is authorized by the application's own approval state; it does not require Agent Core approval or an installed Agent Core runtime. Agent Core approval or suspension must not implicitly approve or block a Laravel application producer.
6. The payload is within size, shape, timestamp, and stream constraints.

There are no signed grants, Ed25519 verification, enrollment tokens, or per-agent/per-application bearer credentials in this contract. Do not add such requirements.

## Transport and validation

- Use HTTPS/TLS for transport.
- Apply ordinary request throttling, schema validation, bounded batch/record sizes, timestamp normalization, and idempotent batch/record handling.
- Redact obvious secrets in log data and reject unsupported or oversized payloads.
- A public `agent_instance_id` does not provide cryptographic sender authentication. This trade-off is accepted by the project decision; do not disguise it as cryptographic authentication.
- Human administrator access to Central remains protected by Central's normal login controls.

## Producer separation

Agent Core sends host, OS, service, Nginx, and server-log telemetry directly to Central. Laravel Agent sends application, PHP/Laravel, database, queue, scheduler, event, and application-log telemetry directly to Central. Central must not require Agent Core to relay Laravel Agent data.

## Compatibility note

The Central baseline no longer creates agent credentials, application credentials, or signed activation-grant tables. Migration `2026_12_21_000001_drop_legacy_credentials_and_activation_grants` removes those tables from existing databases. The old acknowledgement migration is retained as a guarded historical migration and is a no-op when the grant table is absent. Do not restore the retired tables or bearer/signature flows.

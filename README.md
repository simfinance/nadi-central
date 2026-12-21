> **Authoritative architecture:** [NADI Technical Decision v1.0](docs/NADI-TECHNICAL-DECISION-v1.0.md). This document governs the cross-repository roles, independent direct telemetry delivery by Agent Core and Laravel Agent, Central approval, installation, and the intentionally simple security model. If any statement below conflicts with it, the technical decision takes precedence.

# NADI Central

NADI Central is the control plane and monitoring backend for NADI Agents and their registered Laravel applications.

## Responsibilities

- Register Agent instances and their server identities.
- Register the Laravel applications managed by each Agent.
- Keep new Agent registrations pending until the administrator approves an application registration attached to that Agent.
- Publish control-poll status and per-application monitoring state.
- Accept telemetry only for the registered Agent/server/application relationship and only after administrator approval.
- Forward metrics to Prometheus Remote Write and structured logs/events to Loki Push.

## Agent lifecycle

1. The Laravel installer downloads the Agent release manifest and binary over HTTPS.
2. The Agent registers with Central using its public `agent_instance_id`; no enrollment token or bearer credential is required.
3. Central creates a pending Agent record and pending application registrations.
4. The Agent polls Central for current approval and monitoring state.
5. A Central administrator approves application registrations. The first approved application also marks its Agent as approved; additional applications remain independently gated.
6. Central reports the approved state through control polling.
7. Only then does the Agent collect and submit operational telemetry.

The Agent initiates all connections outbound over HTTPS. Central does not pull telemetry from application servers.

## Identity and approval model

`agent_instance_id` is a public identifier, not a secret or bearer token. Enrollment, control polling, and telemetry ingestion do not use Agent credentials, application credentials, Activation Grants, enrollment tokens, or signed payloads.

Central validates the Agent/server/application ownership relationship, requires the Agent to be approved, and enforces each application's independent approval state before accepting telemetry. The administrative console and its user authentication remain protected independently.

## Agent-facing API

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/nadi/releases/manifest` | HTTPS release manifest |
| POST | `/api/v1/nadi/agent/enroll` | Register Agent and applications |
| POST | `/api/v1/nadi/agent/control/poll` | Read approval and monitoring state |
| POST | `/api/v1/nadi/agent/telemetry/batches` | Submit approved telemetry batches |

The Agent-facing endpoints are rate-limited and validate request schemas. They do not require bearer authentication. Administrative routes continue to require an authenticated Central administrator.

## Release delivery

The release manifest is plain JSON delivered over HTTPS. The installer validates its schema, release identity, artifact metadata, HTTPS URL, and size limits. There is no release-signing key, detached signature, or publisher checksum requirement.

## Telemetry streams

Implemented streams include:

- Server metrics and available Nginx service/status metrics.
- Laravel application metrics, HTTP request/error metrics, and bounded application events.
- Database probe/connection metrics.
- Queue and scheduler metrics/events.
- Redacted application logs and explicitly enabled Nginx/system error logs.

Application events are structured log records sent to Loki only when Central's `NADI_TELEMETRY_LOGS_ENABLED` setting is true; this setting defaults to false and is reported to Agents in Control Poll. Numeric metric streams are sent to Prometheus Remote Write. Unsupported or unavailable sources are not replaced with synthetic data.

## Configuration and operations

- Configure Prometheus Remote Write and Loki Push destinations through Central's telemetry outbox configuration.
- Keep Central administrator credentials and backend credentials in the deployment secret store; never commit them.
- Review pending Agent/application registrations before approval.
- Use Central telemetry status and backend delivery results to diagnose rejected or delayed batches.

CI validates PHP tests, migrations, telemetry ingestion, Prometheus Remote Write, and Loki Push integration. A live Agent installation and administrator approval test is still required in the target environment.
